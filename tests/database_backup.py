"""Run with python3 tests/database_backup.py. Uses a temporary client tree and no database."""
import json
from pathlib import Path
import subprocess
import tempfile

source = (Path(__file__).resolve().parents[1] / 'lib/class.SiteAgentDatabaseBackup.php').read_text()
bootstrap = r"""<?php
define('CMS_VERSION','test');
define('CMS_ROOT_PATH',__DIR__);
require __DIR__.'/backup.php';
class cms_utils {
    static function get_module($name) { return new self(); }
    function GetPreference($name,$default) { return $GLOBALS['argv'][2]; }
    function GetConfig() {
        return ['db_prefix'=>'cms_', 'db_hostname'=>'localhost', 'db_name'=>'example',
                'db_username'=>'user','db_password'=>'fixture-password'];
    }
    function GetDb() { return $this; }
    function GetCol($sql) { return ['cms_content','unrelated','cms_pages']; }
}
function cmsms() { return new cms_utils(); }
try {
    echo json_encode($argv[1]==='test' ? SiteAgentDatabaseBackup::testClient($argv[2])
        : SiteAgentDatabaseBackup::create());
} catch (DomainException $e) { echo json_encode($e->getMessage()); }
"""
client = """#!/bin/sh
if [ "$2" = "--version" ]; then
    [ "$1" = "--no-defaults" ] && [ "$#" = 2 ] && [ -z "$MYSQL_PWD" ] || exit 1
    echo private-version
    exit 0
fi
[ "$MYSQL_PWD" = fixture-password ] || exit 2
[ "$*" = "--no-defaults --single-transaction --quick --host=localhost --user=user -- example cms_content cms_pages" ] || exit 3
echo private-sql
"""

with tempfile.TemporaryDirectory() as tmp:
    root = Path(tmp).resolve()
    site, storage = root / 'site', root / 'private'
    site.mkdir()
    storage.mkdir()
    # Redirect the fixed directories in a test copy. Production has no path override.
    for directory in ['/usr/bin', '/usr/local/bin', '/opt/homebrew/bin']:
        (root / directory[1:]).mkdir(parents=True)
        source = source.replace("'" + directory + "'", "'" + str(root / directory[1:]) + "'")
    (site / 'backup.php').write_text(source)
    (site / 'run.php').write_text(bootstrap)

    def invoke(action='test', choice='auto', disabled=''):
        result = subprocess.run(['php', '-d', 'sys_temp_dir=' + str(storage),
                                 '-d', 'disable_functions=' + disabled,
                                 str(site / 'run.php'), action, str(choice)],
                                check=True, capture_output=True, text=True)
        assert not result.stderr, result.stderr
        assert 'private-' not in result.stdout and 'fixture-password' not in result.stdout
        return json.loads(result.stdout)

    local = root / 'usr/local/bin/mysqldump'
    assert invoke() == 'missing'
    assert 'No supported' in invoke('dump')
    local.write_text(client)
    assert invoke() == 'missing'
    local.chmod(0o700)
    assert invoke() == 'ok'
    assert invoke(choice='/bin/sh') == 'missing'
    assert invoke(disabled='proc_open') == 'start'
    assert not list(storage.iterdir())
    receipt = invoke('dump')
    dump = Path(receipt['server_path'])
    assert dump.parent.parent == storage and dump.parent.stat().st_mode & 0o077 == 0
    assert dump.stat().st_mode & 0o777 == 0o600 and dump.stat().st_size == receipt['bytes']
    assert dump.read_text() == 'private-sql\n'
    dump.unlink()
    maria = root / 'usr/local/bin/mariadb-dump'
    maria.write_text('#!/bin/sh\necho private-error >&2\necho private-partial\nexit 1\n')
    maria.chmod(0o700)
    assert invoke() == 'failed' and invoke(choice=local) == 'ok'
    assert 'exited unsuccessfully' in invoke('dump')
    assert 'could not start' in invoke('dump', disabled='proc_open')
    assert not list(storage.rglob('*.sql'))
    maria.unlink()
    assert invoke(choice=maria) == 'missing'
    assert 'No supported' in invoke('dump', '/bin/sh')
    print('Database client discovery, overrides, safe diagnostics and private dump checks passed.')
