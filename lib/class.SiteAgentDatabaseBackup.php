<?php
#--------------------------------------------------
# See LICENSE for full license information.
#--------------------------------------------------
if (!defined('CMS_VERSION')) exit;
/** Store a prefix-scoped dump privately on the server. Never stream database contents over MCP. */
final class SiteAgentDatabaseBackup
{
    const PREF = 'db_dump_client';

    // Only host-installed clients. Neither PATH nor tool arguments supply an executable.
    public static function clients()
    {
        $dirs=['/usr/bin','/usr/local/bin'];
        if (PHP_OS_FAMILY==='Darwin') $dirs[]='/opt/homebrew/bin';
        $clients=[];
        foreach (['mariadb-dump','mysqldump'] as $name) {
            foreach ($dirs as $dir) {
                $path=$dir.'/'.$name;
                if (@is_file($path) && @is_executable($path)) $clients[]=$path;
            }
        }
        return $clients;
    }

    private static function resolve($choice)
    {
        $clients=self::clients();
        if ($choice==='auto') $choice=$clients[0] ?? null;
        return in_array($choice,$clients,true) ? $choice : null;
    }

    private static function run($binary,$args,$out,$env=[])
    {
        if (!function_exists('proc_open') || !function_exists('proc_close')) return 'start';
        $env['PATH']='/usr/bin:/bin';
        $proc=@proc_open(array_merge([$binary],$args),
            [0=>['file','/dev/null','r'],1=>$out,2=>['file','/dev/null','w']],$pipes,null,$env);
        if (!is_resource($proc)) return 'start';
        return proc_close($proc)===0 ? 'ok' : 'failed';
    }

    public static function testClient($choice)
    {
        $binary=self::resolve($choice);
        if (!$binary) return 'missing';
        // No connection settings, database credentials or output are needed for a version check.
        return self::run($binary,['--no-defaults','--version'],['file','/dev/null','w']);
    }

    public static function create()
    {
        $config=cmsms()->GetConfig();
        $prefix=$config['db_prefix'];
        if (!is_string($prefix) || $prefix==='') throw new DomainException('A site table prefix is required');
        $tables=array_values(array_filter(cmsms()->GetDb()->GetCol('SHOW TABLES'),function ($name) use ($prefix) {
            return strpos($name,$prefix)===0;
        }));
        if (!$tables) throw new DomainException('No site tables found');
        $binary=self::resolve(cms_utils::get_module('SiteAgent')->GetPreference(self::PREF,'auto'));
        if (!$binary) throw new DomainException('No supported database dump client available. Check Database settings.');
        if (!function_exists('posix_geteuid')) throw new DomainException('Cannot verify private backup storage');
        $root=realpath(CMS_ROOT_PATH);
        $tmp=realpath(sys_get_temp_dir());
        if (!$tmp || !$root || $tmp===$root || strpos($tmp,$root.DIRECTORY_SEPARATOR)===0) throw new DomainException('Private temporary storage unavailable');
        $dir=$tmp.'/siteagent-'.substr(hash('sha256',$root),0,24);
        if (!is_dir($dir) && !@mkdir($dir,0700) && !is_dir($dir)) throw new DomainException('Backup directory unavailable');
        if (is_link($dir) || fileowner($dir)!==posix_geteuid() || (fileperms($dir)&0077)) throw new DomainException('Backup directory is not private');
        $file=$dir.'/'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(8)).'.sql';
        $out=fopen($file,'xb');
        if (!$out) throw new DomainException('Cannot create backup');
        try {
            if (!chmod($file,0600)) throw new RuntimeException('Cannot protect backup');
            $args=array_merge(['--no-defaults','--single-transaction','--quick',
                '--host='.$config['db_hostname'],'--user='.$config['db_username'],'--',$config['db_name']],$tables);
            $result=self::run($binary,$args,$out,['MYSQL_PWD'=>$config['db_password']]);
            if ($result==='start') throw new DomainException('PHP could not start the database dump client');
            if ($result!=='ok') throw new DomainException('Database dump client exited unsuccessfully');
            if (!fflush($out) || fstat($out)['size']<1) throw new RuntimeException('Dump failed');
            return ['filename'=>basename($file),'server_path'=>$file,'bytes'=>fstat($out)['size']];
        } catch (Throwable $e) {
            @unlink($file);
            if ($e instanceof DomainException) throw $e;
            throw new DomainException('Database backup did not complete');
        } finally {
            fclose($out);
        }
    }
}
