<?php
#--------------------------------------------------
# See LICENSE for full license information.
#--------------------------------------------------
if (!defined('CMS_VERSION')) exit;



final class SiteAgentTools
{
    private $uid;
    private $db;
    private $cli=[];
    private $activityCommand;
    private $auditBefore=[];
    private $media=[];

    public function auditDetails(array $args,$value)
    {
        [$module,$name]=$this->activityCommand;
        if ($module==='SiteAgent') {
            return SiteAgentAuditDetails::native($name,$this->auditBefore,$value,$this->media);
        }
        if ($module!=='CMSCLI') {
            return SiteAgentAuditDetails::provider($this->cli[$name]['command'],$name,$args);
        }
        return null;
    }

    public function activityCommand()
    {
        return $this->activityCommand;
    }

    public function __construct($uid)
    {
        $this->uid = $uid;
        $this->db = cmsms()->GetDb();
    }

    private function can($permission)
    {
        return check_permission($this->uid, $permission);
    }

    private function allPages()
    {
        return $this->can('Manage All Content') || $this->can('Modify Any Page');
    }

    public function available()
    {
        $tools = [['name'=>'module_commands','description'=>'List enabled module commands. Filter by module for its version and MCP input schemas.',
            'inputSchema'=>['type'=>'object','properties'=>(object)[
                'module'=>['type'=>'string','description'=>'Exact module name, for example News, LISEArticles or CMSCLI']
            ],'required'=>[],'additionalProperties'=>false]]];
        if ($this->can('Use FileManager Advanced')) {
            $tools = array_merge($tools, SiteAgentMedia::tools());
        }
        $areas = [];
        if (cms_utils::get_module('CMSContentManager') && ($this->allPages() || author_pages($this->uid))) $areas['pages'] = 'page title';
        if ($this->can('Modify Site Preferences')) $areas['settings'] = 'site name';
        foreach ($areas as $area => $field) {
            foreach (['get','update'] as $operation) {
                $properties = [];
                if ($area !== 'settings') $properties['id'] = ['type'=>'integer','minimum'=>1];
                if ($operation === 'update') {
                    $properties['expected'] = ['type'=>'string','description'=>'Current value returned by get'];
                    $properties['value'] = ['type'=>'string','minLength'=>1,'maxLength'=>120];
                }
                $tools[] = ['name'=>$area.'_'.$operation,'description'=>ucfirst($operation).' the '.$field,
                    'inputSchema'=>['type'=>'object','properties'=>(object)$properties,
                    'required'=>array_keys($properties),'additionalProperties'=>false]];
            }
        }
        if (cms_utils::get_module('CMSContentManager')) {
            $pages = new SiteAgentPages($this->uid);
            $tools = array_merge($tools, $pages->catalog());
        }
        return $tools;
    }

    public function catalog()
    {
        $saved=SiteAgentSelection::effective($this->uid);
        $this->cli=SiteAgentCli::entries($this->uid,$saved);
        $native=array_values(array_filter($this->available(),function ($tool) use ($saved) {
            return SiteAgentSelection::enabled('tool/'.$tool['name'],$saved);
        }));
        return array_merge($native,array_column($this->cli,'tool'));
    }

    public function call($name, $args)
    {
        $this->activityCommand=null;
        $this->auditBefore=$this->media=[];
        $catalog = array_column($this->catalog(),null,'name');
        if (!is_string($name) || !isset($catalog[$name])) throw new SiteAgentToolError('TOOL_UNAVAILABLE','Tool unavailable or permission denied');
        $this->activityCommand=[$this->cli[$name]['module'] ?? 'SiteAgent',$name];
        if (isset($this->cli[$name])) return SiteAgentCli::execute($this->uid,$name,$this->cli[$name],$args);
        if (strpos($name,'media_')===0) return SiteAgentMedia::call($this->uid,$name,$args,$this->media);
        if ($name==='module_commands') {
            if (!is_array($args) || array_diff(array_keys($args),['module']) ||
                (array_key_exists('module',$args) && (!is_string($args['module']) ||
                    !preg_match(SiteAgentCommandCatalog::MODULE,$args['module'])))) {
                throw new SiteAgentToolError('INVALID_ARGUMENTS','Invalid module filter');
            }
            $objects=null;
            return ['value'=>SiteAgentSelection::inventory(
                SiteAgentCommandCatalog::read($objects,$this->uid),$this->cli,$args['module'] ?? null
            )];
        }
        if (in_array($name,['pages_list','pages_create','pages_read','pages_edit','pages_delete'],true)) {
            return (new SiteAgentPages($this->uid))->call($name,$args,$catalog[$name]['inputSchema'],$this->auditBefore);
        }
        $keys = $catalog[$name]['inputSchema']['required'];
        if (!is_array($args) || array_diff($keys,array_keys($args)) || array_diff(array_keys($args),$keys)) throw new SiteAgentToolError('INVALID_ARGUMENTS','Invalid arguments');
        [$area,$operation] = explode('_',$name);
        $id = $args['id'] ?? 0;
        if ($area !== 'settings' && (!is_int($id) || $id < 1)) throw new DomainException('Invalid ID');
        $change = $operation === 'update';
        if ($change && (!is_string($args['expected']) || !is_string($args['value']) || trim($args['value']) === '' ||
            mb_strlen($args['value']) > 120 || preg_match('/[<>\x00-\x1f{}]/u',$args['value']))) throw new DomainException('A plain-text value of 1 to 120 characters is required');
        $table = CMS_DB_PREFIX;
        $this->db->BeginTrans();
        try {
            if ($area === 'pages') {
                if (!$this->allPages() && !in_array($id,author_pages($this->uid))) throw new DomainException('Page unavailable');
                $value = $this->db->GetOne('SELECT content_name FROM '.$table.'content WHERE content_id=? LIMIT 1 FOR UPDATE',[$id]);
            } else {
                $current = $this->db->GetOne('SELECT sitepref_value FROM '.$table.'siteprefs WHERE sitepref_name=? LIMIT 1 FOR UPDATE',['sitename']);
                $value = is_string($current) ? $current : 'CMSMS Website';
            }
            if (!is_string($value)) throw new DomainException('Record unavailable');
            if ($change && $value !== $args['expected']) throw new DomainException('Value has changed. Read it again.');
            if ($change && $value !== $args['value']) {
                $this->auditBefore['value']=$value;
                $value = $args['value'];
                if ($area === 'pages') {
                    $page = ContentOperations::get_instance()->LoadContentFromId($id,true);
                    if (!$page) throw new DomainException('Page unavailable');
                    if ($page->Type()==='mams_protected_page') throw new DomainException('Use pages_edit with a revision for protected pages.');
                    $page->SetName($value);
                    $page->SetLastModifiedBy($this->uid);
                    $page->Save();
                    $this->auditBefore['saved']=$page->Name();
                } else {
                    cms_siteprefs::set('sitename',$value);
                }
                audit($id,'SiteAgent',$name.' by CMSMS user '.$this->uid);
            }
        } catch (Throwable $e) {
            
            $this->db->RollbackTrans();
            throw $e;
        }
        if (!$this->db->CommitTrans()) throw new RuntimeException('Transaction failed');
        return ['value'=>$value];
    }
}
