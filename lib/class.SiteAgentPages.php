<?php
#--------------------------------------------------
# See LICENSE for full license information.
#--------------------------------------------------
if (!defined('CMS_VERSION')) exit;
$root=cmsms()->GetConfig()['root_path'];
foreach ([$root.'/modules/cmscli/cmscli.phar',$root.'/cmscli.phar'] as $package) {
    if (is_file($package)) {
        require_once 'phar://'.$package.'/vendor/autoload.php';
        break;
    }
}
if (!class_exists(\CMSMS\CLI\PageOperations::class)) require_once __DIR__.'/CmscliPageOperations.php';

use CMSMS\CLI\PageOperations;

final class SiteAgentPages
{
    private $uid;
    private $db;
    private $global;

    // Tool field => [type, max length, ContentBase::FillParams key, core property name, value rule]
    // Value rules: line (single line plain text), raw (HTML or Smarty, Manage All Content only),
    // alias, url, file, target, id, tab, flag.
    private const FIELDS = [
        'title'           => ['string',120,'title','title','line'],
        'menu_text'       => ['string',120,'menutext','menutext','line'],
        'alias'           => ['string',100,'alias','alias','alias'],
        'page_url'        => ['string',255,'page_url','page_url','url'],
        'parent_id'       => ['integer',0,'parent_id','parent','id'],
        'template_id'     => ['integer',0,'template_id','template','id'],
        'design_id'       => ['integer',0,'design_id','design_id','id'],
        'active'          => ['boolean',0,'active','active','flag'],
        'show_in_menu'    => ['boolean',0,'showinmenu','showinmenu','flag'],
        'cachable'        => ['boolean',0,'cachable','cachable','flag'],
        'secure'          => ['boolean',0,'secure','secure','flag'],
        'searchable'      => ['boolean',0,'searchable','searchable','flag'],
        'disable_wysiwyg' => ['boolean',0,'disable_wysiwyg','disable_wysiwyg','flag'],
        'wants_children'  => ['boolean',0,'wantschildren','wantschildren','flag'],
        'title_attribute' => ['string',255,'titleattribute','titleattribute','line'],
        'access_key'      => ['string',1,'accesskey','accesskey','line'],
        'tab_index'       => ['integer',0,'tabindex','tabindex','tab'],
        'target'          => ['string',10,'target','target','target'],
        'image'           => ['string',255,'image','image','file'],
        'thumbnail'       => ['string',255,'thumbnail','thumbnail','file'],
        'extra1'          => ['string',255,'extra1','extra1','line'],
        'extra2'          => ['string',255,'extra2','extra2','line'],
        'extra3'          => ['string',255,'extra3','extra3','line'],
        'metadata'        => ['string',12000,'metadata','pagemetadata','raw'],
        'pagedata'        => ['string',12000,'pagedata','pagedata','raw'],
    ];

    private const DESCRIPTIONS = [
        'title'=>'Page title','menu_text'=>'Menu text. Defaults to the title','alias'=>'Page alias. Empty creates one from the title',
        'page_url'=>'Page URL slug relative to the site root','parent_id'=>'Parent page ID',
        'template_id'=>'Page template ID','design_id'=>'Design ID','active'=>'Published','show_in_menu'=>'Show in menus',
        'cachable'=>'Cachable','secure'=>'Serve over https','searchable'=>'Include in site search','disable_wysiwyg'=>'Disable the WYSIWYG editor',
        'wants_children'=>'Allow child pages','title_attribute'=>'Title attribute (description) of the menu link','access_key'=>'Access key (one character)',
        'tab_index'=>'Tab index','target'=>'Link target: empty, _blank, _self, _parent or _top','image'=>'Image path relative to the uploads folder',
        'thumbnail'=>'Thumbnail path relative to the uploads folder','extra1'=>'Extra field 1','extra2'=>'Extra field 2','extra3'=>'Extra field 3',
        'metadata'=>'Page specific metadata. Raw HTML for the page head','pagedata'=>'Smarty data for the page. Raw Smarty',
    ];

    public function __construct($uid)
    {
        $this->uid = $uid;
        $this->db = cmsms()->GetDb();
        $this->global = check_permission($uid,'Manage All Content') || check_permission($uid,'Modify Any Page');
    }

    public function canEdit($id = null)
    {
        if ($this->global) return true;
        $pages = author_pages($this->uid) ?: [];
        return $id === null ? (bool)$pages : in_array($id,$pages);
    }

    // Same rule as ContentBase::GetEditableProperties(), which needs a web session and cannot be used here.
    private function allowedField($key)
    {
        $spec = self::FIELDS[$key];
        if (check_permission($this->uid,'Manage All Content')) return true;
        if ($spec[4] === 'raw') return false;
        $basic = ['title','parent'];
        $extra = cms_siteprefs::get('basic_attributes');
        if ($extra) $basic = array_merge(explode(',',$extra),$basic);
        return in_array($spec[3],$basic,true);
    }

    public static function activityFields(array $args)
    {
        $names=array_merge(array_keys(self::FIELDS),['body_text','body_html','content_blocks','content_blocks_html']);
        return array_intersect($names,array_keys($args));
    }

    private function fieldSchema()
    {
        $props = [];
        foreach (self::FIELDS as $key=>$spec) {
            if (!$this->allowedField($key)) continue;
            $schema = ['type'=>$spec[0],'description'=>self::DESCRIPTIONS[$key]];
            if ($spec[0]==='string') $schema['maxLength'] = $spec[1];
            if ($spec[4]==='id') $schema['minimum'] = 1;
            if ($spec[4]==='tab') { $schema['minimum'] = 0; $schema['maximum'] = 32767; }
            $props[$key] = $schema;
        }
        return $props;
    }

    public function catalog()
    {
        $id = ['type'=>'integer','minimum'=>1];
        $body = ['type'=>'string','maxLength'=>12000,'description'=>'Replace the default block (content_en) with plain text. Existing markup is lost and HTML is escaped'];
        $blocks = ['type'=>'object','additionalProperties'=>['type'=>'string','maxLength'=>12000],
            'description'=>'Plain text values for the other content blocks of the page template, keyed by block id as returned by pages_read'];
        $content = ['body_text'=>$body,'content_blocks'=>$blocks];
        if (check_permission($this->uid,'Manage All Content')) {
            $content['body_html'] = ['type'=>'string','maxLength'=>12000,'description'=>'HTML source for the default block. Preserve existing static Smarty embeds exactly.'];
            $content['content_blocks_html'] = ['type'=>'object','additionalProperties'=>['type'=>'string','maxLength'=>12000],
                'description'=>'HTML source keyed by template block id. Omit untouched blocks.'];
        }
        $fields = $this->fieldSchema();
        $tools = [];
        $add = function ($name,$description,$properties,$required) use (&$tools) {
            $tools[] = ['name'=>$name,'description'=>$description,'inputSchema'=>['type'=>'object',
                'properties'=>(object)$properties,'required'=>$required,'additionalProperties'=>false]];
        };
        if ($this->canEdit() || check_permission($this->uid,'Add Pages')) {
            $add('pages_list','List accessible pages in hierarchy order',['parent_id'=>$id],[]);
        }
        if ($this->canEdit()) {
            $add('pages_read','Read an editable standard or MAMS protected page with all its fields, content blocks and revision',['id'=>$id],['id']);
            $add('pages_edit','Update any listed field of a page using the revision from pages_read. Send only the fields to change. MAMS protected pages support title, menu text, content blocks, template and design. Moving a page to the root is not supported.',
                array_merge(['id'=>$id,'revision'=>['type'=>'string']],$fields,$content),['id','revision']);
        }
        if ($this->canEdit() && check_permission($this->uid,'Remove Pages')) {
            $add('pages_delete','Permanently delete an editable standard page that has no child pages, using the revision from pages_read. The default page cannot be deleted.',
                ['id'=>$id,'revision'=>['type'=>'string']],['id','revision']);
        }
        if (check_permission($this->uid,'Add Pages')) {
            $add('pages_create','Create a standard page. It is inactive and hidden from menus unless active or show_in_menu is set. Supply an editable parent unless root creation is permitted. If alias is unavailable, CMSMS handles automatic alias generation.',
                array_merge($fields,$content),isset($fields['alias']) ? ['title','alias'] : ['title']);
        }
        return $tools;
    }

    // Content block ids of the page template, read from the template source and from every parent it extends
    // with either CMSMS resource prefix (cms_template: or template:). ContentBase depends on the
    // {content} compiler registration, which the front controller has already taken.
    private function blockIds($page)
    {
        static $cache = [];
        $tid = (int)$page->TemplateId();
        if (isset($cache[$tid])) return $cache[$tid];
        $ids = [];
        $queue = [$tid];
        $seen = [];
        while ($queue && count($seen) < 10) {
            $next = array_shift($queue);
            if (isset($seen[(string)$next])) continue;
            $seen[(string)$next] = true;
            try {
                $source = (string)CmsLayoutTemplate::load($next)->get_content();
            } catch (Throwable $e) {
                continue;
            }
            $source = preg_replace('/\{literal\}.*?\{\/literal\}/s','',$source);
            if (preg_match_all('/\{(content|content_image|content_module)(\s[^}]*)?\}/',$source,$m,PREG_SET_ORDER)) {
                foreach ($m as $tag) {
                    $name = '';
                    if (isset($tag[2]) && preg_match('/\bblock\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s}]+))/',$tag[2],$b)) {
                        $name = $b[1] !== '' ? $b[1] : ($b[2] ?? ($b[3] ?? ''));
                    }
                    if ($name === '' && $tag[1] === 'content') $name = 'content_en';
                    $name = str_replace(' ','_',trim($name));
                    if ($name !== '') $ids[$name] = $name;
                }
            }
            // Smarty inheritance: only parents stored as CMSMS templates can be followed.
            if (preg_match_all('/\{extends\s+file\s*=\s*(?:"([^"]*)"|\'([^\']*)\')[^}]*\}/',$source,$e,PREG_SET_ORDER)) {
                foreach ($e as $tag) {
                    $files = $tag[1] !== '' ? $tag[1] : ($tag[2] ?? '');
                    foreach (explode('|',$files) as $part) {
                        if (preg_match('/^(?:cms_)?template:(.+)$/D',trim($part),$p)) $queue[] = trim($p[1]);
                    }
                }
            }
        }
        return $cache[$tid] = array_values($ids);
    }
    // Validation of the standard fields. Content::ValidateData() is skipped for the same reason as in blockIds().
    private function validatePage($page,$needsContentBlock = true)
    {
        $errors = (new ReflectionMethod('ContentBase','ValidateData'))->invoke($page);
        $errors = is_array($errors) ? $errors : [];
        if ((int)$page->TemplateId() < 1) $errors[] = 'A template is required';
        if ($needsContentBlock && !in_array('content_en',$this->blockIds($page),true)) $errors[] = 'The page template has no default content block';
        return $errors;
    }

    private function snapshot($page)
    {
        $blocks = [];
        foreach ($this->blockIds($page) as $block) {
            if ($block !== 'content_en') $blocks[$block] = (string)$page->GetPropertyValue($block);
        }
        $prop = function ($name) use ($page) { return (string)$page->GetPropertyValue($name); };
        $flag = function ($name) use ($page) {
            $v = $page->GetPropertyValue($name);
            return $v === null || $v === '' ? null : (bool)(int)$v;
        };
        $data = ['id'=>(int)$page->Id(),'type'=>$page->Type(),'title'=>$page->Name(),'menu_text'=>$page->MenuText(),'alias'=>$page->Alias(),
            'page_url'=>(string)$page->URL(),'url'=>$page->GetURL(),'parent_id'=>(int)$page->ParentId(),'owner_id'=>(int)$page->Owner(),
            'additional_editors'=>array_map('intval',(array)$page->GetAdditionalEditors()),
            'template_id'=>(int)$page->TemplateId(),'design_id'=>(int)$page->GetPropertyValue('design_id'),
            'active'=>(bool)$page->Active(),'default_page'=>(bool)$page->DefaultContent(),'show_in_menu'=>(bool)$page->ShowInMenu(),
            'cachable'=>(bool)$page->Cachable(),'secure'=>(bool)$page->Secure(),'searchable'=>$flag('searchable'),
            'disable_wysiwyg'=>$flag('disable_wysiwyg'),'wants_children'=>(bool)$page->WantsChildren(),
            'title_attribute'=>(string)$page->TitleAttribute(),'access_key'=>(string)$page->AccessKey(),'tab_index'=>($page->TabIndex()==='' || $page->TabIndex()===null) ? null : (int)$page->TabIndex(),
            'target'=>$prop('target'),'image'=>$prop('image'),'thumbnail'=>$prop('thumbnail'),
            'extra1'=>$prop('extra1'),'extra2'=>$prop('extra2'),'extra3'=>$prop('extra3'),
            'metadata'=>(string)$page->Metadata(),'pagedata'=>$prop('pagedata'),
            'body_html'=>$prop('content_en'),'content_blocks'=>$blocks,
            'created'=>$page->GetCreationDate(),'modified'=>$page->GetModifiedDate(),'last_modified_by'=>(int)$page->LastModifiedBy()];
        if ($page->Type()==='mams_protected_page') {
            $data = array_replace($data, $page->getProtectedEditorState());
        }
        $data['revision'] = hash('sha256',serialize($data));
        unset($data['access_revision']);
        return $data;
    }

    private function escapeBody($text)
    {
        return strtr(htmlspecialchars($text,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8'),['{'=>'&#123;','}'=>'&#125;']);
    }

    // True for the exact name of an installed, active module that provides a Smarty plugin tag, such as {News} or {FormBuilder}.
    private function pluginModule($name)
    {
        static $active = null, $cache = [];
        if (isset($cache[$name])) return $cache[$name];
        if ($active === null) $active = $this->db->GetCol('SELECT module_name FROM '.CMS_DB_PREFIX.'modules WHERE active=1');
        $ok = false;
        if ($name !== 'SiteAgent' && in_array($name,$active,true)) {
            $module = cms_utils::get_module($name);
            $ok = $module && $module->IsPluginModule();
        }
        return $cache[$name] = $ok;
    }

    private function checkedHtml($html, $existing)
    {
        if (!check_permission($this->uid,'Manage All Content')) throw new SiteAgentToolError('PERMISSION_DENIED','HTML editing requires Manage All Content');
        // Static CMS embed directives may stay, but not grow in number beyond what this block already holds.
        $include = '~\{(?:include\s+file=(["\x27])[A-Za-z0-9_./:-]+\1|cms_module(?:\s+[a-zA-Z_]+=(["\x27])[a-zA-Z0-9_-]+\2)+|ldelim|rdelim)\s*\}~';
        preg_match_all($include,$existing,$old);
        preg_match_all($include,$html,$new);
        foreach (array_count_values($new[0]) as $tag=>$count) {
            if ($count > (array_count_values($old[0])[$tag] ?? 0)) throw new DomainException('New template directives are not permitted');
        }
        // A module tag such as {FormBuilder form='contact'} may be added or changed when the module is installed, active
        // and a plugin module, and every parameter is a plain literal: a quoted string without braces, $, backtick, #
        // or backslash (Smarty interpolates those), a number, true or false. Modifiers, variables and nested tags are refused.
        $module = '~\{([A-Za-z][A-Za-z0-9_]*)((?:\s+[A-Za-z_][A-Za-z0-9_]*\s*=\s*(?:"[^"{}$`#\\\\\x00-\x1f]*"|\'[^\'{}$`#\\\\\x00-\x1f]*\'|-?[0-9]+(?:\.[0-9]+)?|true|false))*)\s*\}~';
        $rest = preg_replace($include,'',$html);
        $rest = preg_replace_callback($module,function ($m) { return $this->pluginModule($m[1]) ? '' : $m[0]; },$rest);
        if (preg_match('/[{}]|\x00|<\?/i',$rest)) {
            throw new DomainException('Unsupported template syntax in HTML. Allowed: the include, cms_module, ldelim and rdelim directives already in the block, and tags of installed plugin modules with plain literal parameters, for example {News summarytemplate=\'Simple\'}');
        }
        return $html;
    }
    private function checkValue($key,$value)
    {
        $spec = self::FIELDS[$key];
        switch ($spec[4]) {
        case 'line':
            if (preg_match('/[<>{}\x00-\x1f]/u',$value)) throw new DomainException('Invalid '.$key);
            if ($key==='title' && trim($value)==='') throw new DomainException('Invalid title');
            break;
        case 'raw':
            if (preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f]/',$value)) throw new DomainException('Invalid '.$key);
            break;
        case 'alias':
            if ($value!=='' && !preg_match('/^[a-z][a-z0-9_-]{0,99}$/D',$value)) throw new DomainException('Invalid alias');
            break;
        case 'url':
            if (!preg_match('/^[A-Za-z0-9_\-\/.]{0,255}$/D',$value) || strpos($value,'..')!==false) throw new DomainException('Invalid page_url');
            break;
        case 'file':
            if ($value!=='' && (!preg_match('/^[A-Za-z0-9_\-\/. ]{1,255}$/D',$value) || strpos($value,'..')!==false || $value[0]==='/')) throw new DomainException('Invalid '.$key);
            break;
        case 'target':
            if (!in_array($value,['','_blank','_self','_parent','_top'],true)) throw new DomainException('Invalid target');
            break;
        }
    }

    private function checkTemplateAndDesign($args)
    {
        if (isset($args['template_id'])) {
            try { CmsLayoutTemplate::load($args['template_id']); }
            catch (Throwable $e) { throw new DomainException('Template unavailable'); }
        }
        if (isset($args['design_id'])) {
            try { CmsLayoutCollection::load($args['design_id']); }
            catch (Throwable $e) { throw new DomainException('Design unavailable'); }
        }
    }

    // The admin page editor locks a page while someone has it open. Returns the active lock, or null. An expired lock is removed, as the editor does.
    private function pageLock($id)
    {
        try {
            $lock = CmsLock::load('content',$id);
        } catch (CmsNoLockException $e) {
            return null;
        }
        if ($lock->expired()) {
            $this->releaseLock($lock);
            return null;
        }
        return $lock;
    }

    // CmsLock::delete() compares against the admin session user, which does not exist in an MCP request, so delete the row directly.
    private function releaseLock($lock)
    {
        $this->db->Execute('DELETE FROM '.CMS_DB_PREFIX.'locks WHERE id=? AND type=? AND oid=?',[(int)$lock['id'],'content',(int)$lock['oid']]);
    }

    public function call($name,$args,$schema,&$auditBefore=null)
    {
        $properties = (array)$schema['properties'];
        if (!is_array($args)) throw new SiteAgentToolError('INVALID_ARGUMENTS','Invalid arguments');
        $missing=array_diff($schema['required'],array_keys($args));
        $unknown=array_diff_key($args,$properties);
        if ($missing || $unknown) {
            throw new SiteAgentToolError('INVALID_ARGUMENTS','Invalid arguments',[
                'missing'=>array_values($missing),
                'unknown'=>array_map(static function ($key) {
                    return preg_match('/^[a-zA-Z0-9_-]{1,64}$/D',(string)$key) ? $key : '(invalid name)';
                },array_slice(array_keys($unknown),0,20))
            ]);
        }
        foreach ($args as $key=>$v) {
            $spec=$properties[$key];
            switch ($spec['type']) {
            case 'integer':
                if (!is_int($v) || $v<($spec['minimum'] ?? 1) || $v>($spec['maximum'] ?? PHP_INT_MAX)) throw new DomainException('Invalid '.($key==='id' || substr($key,-3)==='_id' ? $key : 'number'));
                break;
            case 'boolean':
                if (!is_bool($v)) throw new DomainException('Invalid '.$key);
                break;
            case 'object':
                if (!is_array($v) || ($v && array_keys($v)===range(0,count($v)-1))) throw new DomainException('Invalid '.$key);
                foreach ($v as $block=>$text) {
                    if (!is_string($block) || !preg_match('/^[A-Za-z][A-Za-z0-9_]{0,63}$/D',$block) || $block==='content_en' ||
                        !is_string($text) || mb_strlen($text)>12000) throw new DomainException('Invalid content block');
                }
                break;
            default:
                if (!is_string($v) || mb_strlen($v)>($spec['maxLength'] ?? 128)) throw new DomainException('Invalid '.$key);
                if (isset(self::FIELDS[$key])) $this->checkValue($key,$v);
            }
        }
        $parent=$args['parent_id'] ?? -1;
        if ($parent>0 && !$this->canEdit($parent)) throw new DomainException('Parent unavailable');
        if ($name==='pages_list') {
            $where=[]; $params=[];
            if (!$this->global) {
                $params=array_values(author_pages($this->uid) ?: []);
                if (!$params) return ['value'=>[]];
                $where[]='c.content_id IN ('.implode(',',array_fill(0,count($params),'?')).')';
            }
            if ($parent>0) { $where[]='c.parent_id=?'; $params[]=$parent; }
            return ['value'=>PageOperations::rows($this->db,$where,$params)];
        }
        $ops=ContentOperations::get_instance();
        $table=CMS_DB_PREFIX.'content';
        $ownLock=null;
        $this->db->BeginTrans();
        try {
            if ($name==='pages_create') {
                if ($parent===-1 && !$this->global) throw new DomainException('Choose an accessible parent');
                $this->checkTemplateAndDesign($args);
                if ($parent>0) {
                    $parentPage=$ops->LoadContentFromId($parent);
                    if (!$parentPage || !$parentPage->WantsChildren()) throw new DomainException('Parent cannot accept children');
                }
                if (($args['alias'] ?? '')!=='' && $this->db->GetOne('SELECT content_id FROM '.$table.' WHERE content_alias=? LIMIT 1 FOR UPDATE',[$args['alias']])) throw new DomainException('Alias already exists');
                $defaults=CmsContentManagerUtils::get_pagedefaults();
                $page=$ops->CreateNewContent('content');
                if (!$page) throw new RuntimeException('Content type unavailable');
                $page->SetOwner($this->uid);
                $page->SetLastModifiedBy($this->uid);
                $page->SetTemplateId($args['template_id'] ?? $defaults['template_id']);
                $editing=false;
            } else {
                $id=$args['id'];
                if (!$this->canEdit($id)) throw new DomainException('Page unavailable');
                $this->db->GetOne('SELECT content_id FROM '.$table.' WHERE content_id=? LIMIT 1 FOR UPDATE',[$id]);
                $page=$ops->LoadContentFromId($id,true);
                $protected = $page instanceof \MAMS\ProtectedPage && $page->Type()==='mams_protected_page';
                if ($protected && in_array($name,['pages_read','pages_edit'],true)) {
                    if (!is_callable([$page,'getProtectedEditorState']) || !is_callable([$page,'fillProtectedPageEdit'])) {
                        throw new DomainException('Update MAMS to support protected page editing.');
                    }
                    $supported=['id','revision','title','menu_text','template_id','design_id','body_text','body_html','content_blocks','content_blocks_html'];
                    $unsupported=array_diff(array_keys($args),$supported);
                    if ($unsupported) throw new SiteAgentToolError('UNSUPPORTED_FIELDS','Unsupported protected page fields: '.implode(', ',$unsupported),['fields'=>array_values($unsupported)]);
                } elseif (!$page || $page->Type()!=='content') {
                    throw new SiteAgentToolError('UNSUPPORTED_CONTENT_TYPE','Standard page required',['content_type'=>$page ? $page->Type() : null]);
                }
                $editing=true;
                if ($name!=='pages_read') {
                    $lock=$this->pageLock($id);
                    if ($lock && (int)$lock['uid']!==(int)$this->uid) throw new SiteAgentToolError('PAGE_LOCKED','The page is open in the admin editor for another user. Try again when it is closed.');
                    $ownLock=$lock;
                }
                if ($name==='pages_delete') {
                    if (!check_permission($this->uid,'Remove Pages')) throw new SiteAgentToolError('PERMISSION_DENIED','Page deletion is not permitted');
                    if ($page->DefaultContent()) throw new DomainException('The default page cannot be deleted');
                    if ((int)$this->db->GetOne('SELECT COUNT(*) FROM '.$table.' WHERE parent_id=?',[$id]) > 0) throw new DomainException('Delete the child pages first');
                    if ($args['revision']!==$this->snapshot($page)['revision']) throw new SiteAgentToolError('REVISION_CONFLICT','Page changed. Read it again.');
                    $deleted=['id'=>$id,'title'=>$page->Name(),'deleted'=>true];
                    $page->Delete();
                }
                if ($name==='pages_edit') {
                    $auditBefore=$this->snapshot($page);
                    if ($args['revision']!==$auditBefore['revision']) throw new SiteAgentToolError('REVISION_CONFLICT','Page changed. Read it again.');
                    if (!array_diff(array_keys($args),['id','revision'])) throw new DomainException('Supply at least one field to change');
                    $this->checkTemplateAndDesign($args);
                    if (isset($args['parent_id'])) {
                        $newParent=$args['parent_id'];
                        $seen=$newParent;
                        for ($depth=0; $seen>0 && $depth<200; $depth++) {
                            if ($seen===$id) throw new DomainException('A page cannot be moved under itself');
                            $seen=(int)$this->db->GetOne('SELECT parent_id FROM '.$table.' WHERE content_id=?',[$seen]);
                        }
                        $parentPage=$ops->LoadContentFromId($newParent);
                        if (!$parentPage || !$parentPage->WantsChildren()) throw new DomainException('Parent cannot accept children');
                    }
                }
            }
            if ($name==='pages_create' || $name==='pages_edit') {
                if (isset($args['template_id'])) {
                    $template=['template_id'=>$args['template_id']];
                    if ($editing && $protected) $page->fillProtectedPageEdit($template);
                    else $page->FillParams($template,true);
                }
                $params=[];
                foreach (self::FIELDS as $key=>$spec) {
                    if (!array_key_exists($key,$args)) continue;
                    $params[$spec[2]] = $spec[0]==='boolean' ? (int)$args[$key] : $args[$key];
                }
                if ($name==='pages_create') {
                    $params += ['parent_id'=>$parent,'active'=>0,'showinmenu'=>0];
                    if (!isset($params['menutext'])) $params['menutext']=$args['title'];
                } else {
                    unset($params['template_id']);
                }
                // Block values are set directly: FillParams casts any block whose id differs from its name to int.
                $blockValues=[];
                if (isset($args['body_text'])) $blockValues['content_en']=$this->escapeBody($args['body_text']);
                if (!empty($args['content_blocks'])) {
                    $known=$this->blockIds($page);
                    foreach ($args['content_blocks'] as $block=>$text) {
                        if (!in_array($block,$known,true)) throw new DomainException('Unknown content block '.$block);
                        $blockValues[$block]=$this->escapeBody($text);
                    }
                }
                $htmlBlocks=$args['content_blocks_html'] ?? [];
                if (isset($args['body_html'])) $htmlBlocks['content_en']=$args['body_html'];
                foreach ($htmlBlocks as $block=>$html) {
                    if (isset($blockValues[$block])) throw new DomainException('Choose one format per block');
                    if (!in_array($block,$this->blockIds($page),true)) throw new DomainException('Unknown content block '.$block);
                    $blockValues[$block]=$this->checkedHtml($html,(string)$page->GetPropertyValue($block));
                }
                if ($editing && $protected) $page->fillProtectedPageEdit($params);
                else $page->FillParams($params,$editing);
                foreach ($blockValues as $block=>$text) $page->SetPropertyValue($block,$text);
                if ($name==='pages_create') $page->SetOwner($this->uid);
                // A property-only edit does not need the default content block. Creating a page, changing its template or writing body content does.
                $errors=$this->validatePage($page,$name==='pages_create' || array_key_exists('template_id',$args) || array_key_exists('body_text',$args) || array_key_exists('body_html',$args));
                if ($errors) throw new DomainException(implode('. ',array_map('strval',$errors)));
                $page->SetLastModifiedBy($this->uid);
                $page->Save();
                if ($page->Id()<1) throw new RuntimeException('Failed to save page');
            }
            if ($name!=='pages_read') {
                $fields = ($name==='pages_delete') ? '' : ' fields: '.implode(',',array_diff(array_keys($args),['id','revision']));
                audit($page->Id(),'SiteAgent',$name.' by CMSMS user '.(int)$this->uid.$fields);
            }
            $result=isset($deleted) ? $deleted : $this->snapshot($page);
            if (!$this->db->CommitTrans()) throw new RuntimeException('Page commit failed');
            // Like Save in the admin editor, close the page: release the lock this user held on it.
            if ($ownLock) {
                $this->releaseLock($ownLock);
            }
            if (isset($deleted)) {
                $ops->SetAllHierarchyPositions();
                $ops->SetContentModified();
            }
            return ['value'=>$result];
        } catch (Throwable $e) {
            $this->db->RollbackTrans();
            throw $e;
        }
    }
}
