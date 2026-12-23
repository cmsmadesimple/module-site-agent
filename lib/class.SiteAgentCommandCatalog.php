<?php
#--------------------------------------------------
# See LICENSE for full license information.
#--------------------------------------------------
if (!defined('CMS_VERSION')) exit;
/** Metadata from the CLI commands of cmscli (when present) and of installed, active sibling modules. */
final class SiteAgentCommandCatalog
{
    const MODULE = '/^[A-Za-z][A-Za-z0-9_]*$/D';
    const NAME = '/^[a-z][a-z0-9-]{0,63}$/D';
    /** Display hint only: a command whose name has one of these words is labelled, never blocked or confirmed. */
    const DESTRUCTIVE = '/(^|-)(delete|remove|del|rollback)(-|$)/D';
    /** Display hint only, from the command name: a command is labelled read-only when it has a reading word and no writing word. Never an authorization decision. */
    const READ_WORDS = ['list','get','info','scan','show','status','verify','about','check','view','search','find','read'];
    const WRITE_WORDS = ['delete','remove','del','rollback','create','add','edit','set','update','import','install','uninstall','upgrade','activate','deactivate','clear','run','save','send','write','generate','dump','export','reset','move','copy','rename','publish','approve','up','down','password','user'];

    /** cmscli built-ins that SiteAgent neither exposes nor ports. Their names stay reserved so a module cannot claim them, with or without the cmscli package. */
    const CMSCLI_OTHER = ['cmsms-download','content-create','content-delete','content-edit','content-get','content-list','db-import','db-reset','module-install-xml','module-package-xml','module-pref-get','module-pref-set','module-purge'];

    public static function readOnly($name)
    {
        $words = explode('-',(string)$name);
        return (bool)array_intersect($words,self::READ_WORDS) && !array_intersect($words,self::WRITE_WORDS);
    }

    private static function describe($cmd)
    {
        $options = [];
        $local=is_callable([$cmd,'getCliOnlyOptions']) ? $cmd->getCliOnlyOptions() : [];
        foreach ($cmd->getOptions() as $option) {
            if (in_array($option->getName(),$local,true)) continue;
            $options[]=['name'=>$option->getName(),'short'=>$option->getShort(),'mode'=>$option->getMode(),'description'=>$option->getDescription()];
        }
        $operands = [];
        foreach ($cmd->getOperands() as $operand) {
            $operands[]=['name'=>$operand->getName(),'required'=>$operand->isRequired(),'multiple'=>$operand->isMultiple()];
        }
        return ['name'=>$cmd->getName(),'description'=>$cmd->getShortDescription() ?: $cmd->getDescription(),
            'options'=>$options,'operands'=>$operands];
    }

    public static function read(&$objects = null, $uid = null)
    {
        SiteAgentCliRuntime::ensure();
        $result = [];
        $unavailable = [];
        $app = new SiteAgentCliApp();
        $reserved = array_merge(array_keys(SiteAgentCli::BUILTINS),array_keys(SiteAgentDeployment::PERMISSIONS),['module_commands'],self::CMSCLI_OTHER);
        // Built-ins come from the real cmscli package when it is loaded, otherwise from the copy in lib/cliport.
        // Only the commands SiteAgent can run are listed, so the rows are the same either way.
        try {
            $directory=SiteAgentCliRuntime::commandsDirectory();
            $builtins=SiteAgentCli::builtins();
            foreach (new DirectoryIterator($directory) as $file) {
                if ($file->isDot() || $file->getExtension()!=='php') continue;
                $class='CMSMS\\CLI\\Commands\\'.$file->getBasename('.php');
                require_once $file->getPathname();
                if (!is_subclass_of($class, \CMSMS\CLI\GetOptExt\Command::class)) continue;
                $cmd=new $class($app);
                $reserved[]=$cmd->getName();
                if (!isset($builtins[$cmd->getName()])) continue;
                $row=self::describe($cmd);
                $row['description']=SiteAgentCli::description($cmd);
                $row['exposed']=true;
                $row['permission']=$builtins[$cmd->getName()][0];
                $row['destructive']=false;
                $row['readonly']=self::readOnly($cmd->getName());
                $row['source']='cmscli';
                $result['CMSCLI'][]=$row;
                if (is_array($objects)) $objects['CMSCLI'][$cmd->getName()]=$cmd;
            }
            if (empty($result['CMSCLI'])) throw new RuntimeException('No built-in commands found');
            usort($result['CMSCLI'],function($a,$b){return strcmp($a['name'],$b['name']);});
        } catch (Throwable $e) {
            unset($result['CMSCLI']);
            $unavailable[]='CMSCLI';
            audit('','SiteAgent','Command discovery failed for CMSCLI: '.get_class($e));
        }
        // The same discovery cmscli performs: modules that declare the 'clicommands' capability and supply get_cli_commands().
        $active = cmsms()->GetDb()->GetCol('SELECT module_name FROM '.CMS_DB_PREFIX.'modules WHERE active=1');
        $candidates = ModuleOperations::get_modules_with_capability('clicommands') ?: [];
        sort($candidates,SORT_STRING);
        $claimed = [];
        foreach ($candidates as $name) {
            if (!is_string($name) || !preg_match(self::MODULE,$name) || $name==='SiteAgent' || $name==='CMSCLI') continue;
            if (!in_array($name,$active,true)) continue;
            $module = cms_utils::get_module($name);
            if (!$module || !method_exists($module,'get_cli_commands')) continue;
            try {
                $commands = [];
                $found = [];
                foreach ($module->get_cli_commands($app) ?: [] as $cmd) {
                    if (!$cmd instanceof \CMSMS\CLI\GetOptExt\Command) continue;
                    $cmdName = $cmd->getName();
                    if (!is_string($cmdName) || !preg_match(self::NAME,$cmdName) || in_array($cmdName,$reserved,true) ||
                        isset($found[$cmdName]) || SiteAgentCli::layout($cmd)===null) continue;
                    // LISE instances inherit the parent's CLI provider. Publish only its
                    // instance-targeted operations here; global operations belong to LISE.
                    if ($module instanceof LISEInstance && str_starts_with(get_class($cmd), 'LISE\\Commands\\')) {
                        if (!$cmd->getOperand('instance')) continue;
                        $alias = strtolower($name).'_'.$cmdName;
                        if (strlen($alias)>64) $alias = substr($alias,0,47).'_'.substr(hash('sha256',$alias),0,16);
                        $cmdName = $alias;
                    }
                    $found[$cmdName] = $cmd;
                }
                foreach ($found as $cmdName=>$cmd) {
                    $row = self::describe($cmd);
                    $layout=SiteAgentCli::layout($cmd);
                    foreach (['options','operands'] as $kind) {
                        $row[$kind]=array_values(array_filter($row[$kind],static function ($arg) use ($layout) {
                            return isset($layout[$arg['name']]);
                        }));
                    }
                    if ($cmdName !== $cmd->getName()) {
                        $row['name'] = $cmdName;
                        $row['description'] .= ' ('.$name.')';
                        $row['operands'] = array_values(array_filter($row['operands'], static fn($op) => $op['name'] !== 'instance'));
                    }
                    $row['exposed'] = !isset($claimed[$cmdName]);
                    $row['permission'] = '';
                    $row['destructive'] = (bool)preg_match(self::DESTRUCTIVE,$cmd->getName());
                    $row['readonly'] = self::readOnly($cmd->getName());
                    $row['source'] = $name;
                    if ($row['exposed']) {
                        $claimed[$cmdName] = $name;
                        if (is_array($objects)) $objects[$name][$cmdName] = $cmd;
                    } else {
                        audit('','SiteAgent','Command discovery: duplicate command name '.$cmdName.' in '.$name);
                    }
                    $commands[] = $row;
                }
                $result[$name] = $commands;
            } catch (Throwable $e) {
                $unavailable[]=$name;
                audit('','SiteAgent','Command discovery failed for '.$name.': '.get_class($e));
            }
        }
        ksort($result);
        return ['modules'=>(object)$result,'unavailable'=>$unavailable];
    }
}
