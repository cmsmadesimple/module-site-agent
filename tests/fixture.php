<?php
if (PHP_SAPI !== 'cli' || realpath(__DIR__.'/../../..') !== '/home/pixelsolutions/sites/cmsmadesimple.local') exit(1);
chdir(__DIR__.'/../../..');
$_SERVER['HTTP_HOST']='cmsmadesimple.local';
$_SERVER['REQUEST_URI']='/';
require 'lib/include.php';
if (cmsms()->GetConfig()['root_url'] !== 'https://cmsmadesimple.local') exit(1);
ModuleOperations::get_instance()->get_module_instance('SiteAgent','',true);
$name=$argv[2] ?? '';
if (!preg_match('/^sa_test_[a-f0-9]{12}$/D',$name)) exit(1);
$db=cmsms()->GetDb();
$p=CMS_DB_PREFIX;
if (!preg_match('/^[A-Za-z0-9_]*$/D',$p)) exit(1);
$user=UserOperations::get_instance()->LoadUserByUsername($name);
$ops=ContentOperations::get_instance();
if (in_array($argv[1],['report-setup','protected-state','cleanup'],true) && !$ops->LoadContentType('mams_protected_page')) {
    $mams=cms_utils::get_module('MAMS');
    if ($mams) $mams->SetParameters();
}
if ($argv[1]==='selection-backup' && $user) {
    echo json_encode(cms_utils::get_module('SiteAgent')->GetPreference('mcp_command_selection',''));
} elseif (str_starts_with($argv[1],'activity-') && $user) {
    $module=cms_utils::get_module('SiteAgent');
    $table=$p.'module_siteagent_activity';
    $gid=$db->GetOne("SELECT group_id FROM {$p}groups WHERE group_name=?",[$name]);
    if ($gid<=1) exit(2);
    switch ($argv[1]) {
    case 'activity-backup':
        // Never shorten retention on an existing activity history.
        if ($db->GetOne("SELECT COUNT(*) FROM $table")) exit(2);
        echo json_encode($module->GetPreference(SiteAgentActivity::PREF,''));
        break;
    case 'activity-restore':
        $raw=json_decode(stream_get_contents(STDIN),true);
        if (!is_string($raw)) exit(2);
        if ($raw==='') $module->RemovePreference(SiteAgentActivity::PREF);
        else $module->SetPreference(SiteAgentActivity::PREF,$raw);
        break;
    case 'activity-legacy':
        $grant=explode(':',cms_userprefs::get_for_user($user->id,'siteagent_grant',''));
        if (count($grant)!==4 || $grant[2]!=='v2') exit(2);
        cms_userprefs::set_for_user($user->id,'siteagent_grant',implode(':',array_slice($grant,0,3)));
        break;
    case 'activity-review':
        Group::load($gid)->GrantPermission(SiteAgent::VIEW_ACTIVITY);
        break;
    case 'activity-revoke':
        $db->Execute("DELETE FROM {$p}group_perms WHERE group_id=? AND permission_id=?",[$gid,CmsPermission::get_perm_id(SiteAgent::VIEW_ACTIVITY)]);
        break;
    case 'activity-age':
        $db->Execute("UPDATE $table SET occurred=? WHERE user_id=?",[time()-172800,$user->id]);
        break;
    case 'activity-list':
        echo json_encode($db->GetArray("SELECT * FROM $table WHERE user_id=? ORDER BY id",[$user->id]));
        break;
    }
} elseif ($argv[1]==='media-settings-backup' && $user) {
    echo json_encode(cms_utils::get_module('SiteAgent')->GetPreference(SiteAgentMediaSettings::PREF,''));
} elseif ($argv[1]==='media-settings-restore' && $user) {
    $module=cms_utils::get_module('SiteAgent');
    $value=json_decode(stream_get_contents(STDIN),true);
    if (!is_string($value)) exit(2);
    if ($value==='') $module->RemovePreference(SiteAgentMediaSettings::PREF);
    else $module->SetPreference(SiteAgentMediaSettings::PREF,$value);
} elseif ($argv[1]==='selection-restore' && $user) {
    $module=cms_utils::get_module('SiteAgent');
    $value=json_decode(stream_get_contents(STDIN),true);
    if (!is_string($value)) exit(2);
    if ($value==='') $module->RemovePreference('mcp_command_selection');
    else $module->SetPreference('mcp_command_selection',$value);
} elseif (in_array($argv[1],['create','create-admin'],true)) {
    if ($user) exit(1);
    $password=bin2hex(random_bytes(24));
    $user=new User();
    $user->username=$name;
    $user->SetPassword($password);
    $user->active=true;
    if (!$user->Save()) exit(1);
    $group=new Group();
    $group->name=$name;
    $group->active=true;
    if (!$group->Save()) exit(2);
    foreach (['Modify News','Modify Site Preferences','Use SiteAgent','Manage SiteAgent Commands'] as $perm) { $group->GrantPermission($perm); }
    UserOperations::get_instance()->AddMemberGroup($user->id,$group->id);
    $page=$ops->CreateNewContent('content');
    $page->SetAlias($name,false);
    $page->SetName($name);
    $page->SetMenuText($name);
    $page->SetOwner($user->id);
    $page->SetActive(false);
    $page->SetShowInMenu(false);
    $page->SetParentId(-1);
    $page->SetTemplateId($db->GetOne('SELECT template_id FROM '.$p.'content WHERE default_content=?',[1]));
    $page->Save();
    // Sample data for a discovered sibling provider (module_news rows are fixture data, removed in cleanup).
    $id=$db->GenID($p.'module_news_seq');
    $cat=$db->GetOne('SELECT MIN(news_category_id) FROM '.$p.'module_news_categories WHERE news_category_id>?',[0]);
    if (!$db->Execute('INSERT INTO '.$p.'module_news (news_id,news_category_id,news_title,news_data,status,news_date,create_date,modified_date,author_id,searchable) VALUES (?,?,?,?,\'draft\',NOW(),NOW(),NOW(),?,0)',[$id,$cat,$name,$name,$user->id])) exit(1);
    if ($argv[1]==='create-admin') UserOperations::get_instance()->AddMemberGroup($user->id,1);
    echo json_encode(['password'=>$password,'page'=>(int)$page->Id(),'news'=>(int)$id,'group'=>(int)$group->id]);
} elseif (strpos($argv[1],'batch-')===0 && $user) {
    $mod=ModuleOperations::get_instance()->get_module_instance('LISETestArticles','',true);
    $table=$p.'module_lisetestarticles_';
    $group=Group::load($db->GetOne("SELECT group_id FROM {$p}groups WHERE group_name=?",[$name]));
    switch ($argv[1]) {
    case 'batch-setup':
        if ($db->GetOne("SELECT COUNT(*) FROM {$table}fielddef") || $mod->GetPreference('reindex_search')) exit(2);
        foreach (['Categories'=>'topics','TextInput'=>'note','CoreFilePicker'=>'image'] as $type=>$suffix) {
            $field=LISEFielddefOperations::LoadFielddefByType($type,$mod);
            $field->SetName($name.$suffix);
            $field->SetAlias($name.$suffix);
            $field->SetRequired(0);
            $field->SetDesc('');
            if ($type==='Categories') $field->SetOptionValue('subtype','MultiSelect');
            LISEFielddefOperations::Save($mod,$field);
        }
        foreach (['red','blue'] as $suffix) {
            $cat=$mod->InitiateCategory();
            $cat->name=$cat->alias=$name.$suffix;
            $cat->active=1;
            $cat->parent_id=-1;
            $mod->SaveCategory($cat);
        }
        $token=$user->id.'.'.bin2hex(random_bytes(32));
        cms_userprefs::set_for_user($user->id,'siteagent_grant',(time()+300).':'.hash('sha256',$token).':v2');
        echo json_encode([$token,(int)$cat->category_id]);
        break;
    case 'batch-second-user':
        $group->GrantPermission('lisetestarticles_modify_item');
        $group->GrantPermission('lisetestarticles_remove_item');
        $token=$user->id.'.'.bin2hex(random_bytes(32));
        cms_userprefs::set_for_user($user->id,'siteagent_grant',(time()+300).':'.hash('sha256',$token).':v2');
        echo $token;
        break;
    case 'batch-write':
        $group->GrantPermission('lisetestarticles_modify_item');
        $group->GrantPermission('Use FileManager Advanced');
        break;
    case 'batch-approve':
        $group->GrantPermission('lisetestarticles_approve_item');
        break;
    case 'batch-remove':
        $group->GrantPermission('lisetestarticles_remove_item');
        break;
    case 'batch-count':
        echo $db->GetOne("SELECT COUNT(*) FROM {$table}item WHERE owner=?",[$user->id]);
        break;
    case 'batch-cleanup':
        foreach ($db->GetCol("SELECT item_id FROM {$table}item WHERE owner=? ORDER BY item_id DESC",[$user->id]) as $id) {
            $mod->DeleteItemById($id);
        }
        foreach (['red','blue'] as $suffix) {
            $id=$db->GetOne("SELECT category_id FROM {$table}category WHERE category_alias=?",[$name.$suffix]);
            if ($id) $mod->DeleteCategoryById($id);
        }
        foreach (['topics','note','image'] as $suffix) {
            $id=$db->GetOne("SELECT fielddef_id FROM {$table}fielddef WHERE alias=?",[$name.$suffix]);
            if ($id) LISEFielddefOperations::Delete($mod,$id);
        }
        break;
    }
} elseif ($argv[1]==='media-version' && $user) {
    $old=$db->GetOne('SELECT version FROM '.$p.'modules WHERE module_name=?',['SiteAgent']);
    $db->Execute('UPDATE '.$p.'modules SET version=? WHERE module_name=?',[cms_utils::get_module('SiteAgent')->GetVersion(),'SiteAgent']);
    \CMSMS\internal\global_cache::clear('modules');
    echo $old;
} elseif ($argv[1]==='restore-version' && $user) {
    $db->Execute('UPDATE '.$p.'modules SET version=? WHERE module_name=?',[stream_get_contents(STDIN),'SiteAgent']);
    \CMSMS\internal\global_cache::clear('modules');
} elseif ($argv[1]==='protected-state' && $user) {
    $id=$db->GetOne('SELECT content_id FROM '.$p.'content WHERE owner_id=? AND content_alias=?',[$user->id,$name.'_child']);
    $page=$ops->LoadContentFromId($id);
    echo json_encode($page->getProtectedEditorState());
} elseif ($argv[1]==='report-props' && $user) {
    $mams=cms_utils::get_module('MAMS');
    $perm='Modify MAMSUserProps';
    if (!$db->GetOne("SELECT permission_id FROM {$p}permissions WHERE permission_name=?",[$perm])) {
        $mams->CreatePermission($perm,$name);
    }
    $gid=$db->GetOne('SELECT group_id FROM '.$p.'groups WHERE group_name=?',[$name]);
    Group::load($gid)->GrantPermission($perm);
    if ($mams->GetPropertyDefn($name) || !$mams->AddPropertyDefn($name,$name,$mams::FIELDTYPE_TEXT,20,50)[0]) exit(2);
} elseif ($argv[1]==='report-props-cleanup' && $user) {
    $mams=cms_utils::get_module('MAMS');
    if ($mams->GetPropertyDefn($name)) $mams->DeletePropertyDefn($name);
    $perm='Modify MAMSUserProps';
    if ($db->GetOne("SELECT permission_id FROM {$p}permissions WHERE permission_name=? AND permission_text=?",[$perm,$name])) {
        $mams->RemovePermission($perm);
    }
} elseif ($argv[1]==='report-grant' && $user) {
    $gid=$db->GetOne('SELECT group_id FROM '.$p.'groups WHERE group_name=?',[$name]);
    $group=Group::load($gid);
    $group->GrantPermission('Manage Groups');
} elseif (in_array($argv[1],['media-setup','report-setup'],true) && $user) {
    $tid=$db->GetOne('SELECT template_id FROM '.$p.'content WHERE default_content=1');
    $tpl=new CmsLayoutTemplate();
    $tpl->set_name($name);
    $tpl->set_type(CmsLayoutTemplate::load($tid)->get_type_id());
    $tpl->set_owner($user->id);
    if ($argv[1]==='media-setup') {
        // Older CMSMS layouts use the template: alias for a database parent.
        $base=new CmsLayoutTemplate();
        $base->set_name($name.'_base');
        $base->set_type($tpl->get_type_id());
        $base->set_owner($user->id);
        $base->set_content('{content}{content block="sidebar"}{block name="extra"}{/block}');
        $base->save();
        $tpl->set_content('{extends file="template:'.$name.'_base"}{block name="extra"}{content block="footer"}{/block}');
    } else {
        $tpl->set_content('{content}{content block="sidebar"}{content block="footer"}');
    }
    $tpl->save();
    $id=$db->GetOne('SELECT content_id FROM '.$p.'content WHERE content_alias=?',[$name]);
    $page=$ops->LoadContentFromId($id);
    if ($argv[1]==='report-setup') {
        $gid=$db->GetOne('SELECT group_id FROM '.$p.'groups WHERE group_name=?',[$name]);
        Group::load($gid)->GrantPermission('Modify Templates');
        $page=$ops->CreateNewContent('mams_protected_page');
        $page->SetOwner($user->id);
        $page->SetTemplateId($tpl->get_id());
        $page->FillParams(['__mams_groups__'=>['9876501','9876502']],true);
        $page->SetAlias($name.'_child',false);
        $page->SetName($name.'_child');
        $page->SetMenuText($name.'_child');
        $page->SetActive(false);
        $page->SetShowInMenu(false);
        $page->SetParentId($id);
    }
    $page->SetTemplateId($tpl->get_id());
    $page->SetPropertyValue('content_en',"<p>Old copy</p><form data-id='upload'>{cms_module module='Pixelion' action='upload'}</form>");
    $page->SetPropertyValue('sidebar','<b>Sidebar</b>');
    $page->SetPropertyValue('footer','<em>Footer</em>');
    $page->Save();
    $token=bin2hex(random_bytes(32));
    cms_userprefs::set_for_user($user->id,'siteagent_grant',(time()+300).':'.hash('sha256',$user->id.'.'.$token).':v2');
    cms_utils::get_module('SiteAgent')->SetPreference(SiteAgentSelection::PREF,json_encode(['tool/pages_read','tool/pages_edit','tool/pages_create','tool/media_upload_image']));
    if ($argv[1]==='report-setup') {
        echo json_encode([$user->id.'.'.$token,(int)$page->Id(),$page->GetPropertyValue('__mams_data__')===serialize(['groups'=>['9876501','9876502']])]);
    } else echo $user->id.'.'.$token;
} elseif ($argv[1]==='media-grant' && $user) {
    $group=Group::load($db->GetOne('SELECT group_id FROM '.$p.'groups WHERE group_name=?',[$name]));
    $group->GrantPermission('Manage All Content');
    $group->GrantPermission('Use FileManager Advanced');
    $group->GrantPermission('Add Pages');
} elseif (in_array($argv[1],['personal-grant','personal-restrict','personal-revoke'],true) && $user) {
    $group=Group::load($db->GetOne('SELECT group_id FROM '.$p.'groups WHERE group_name=?',[$name]));
    if ($argv[1]==='personal-grant') {
        foreach (['Add Pages','lisemyproducts_modify_item','lisetestarticles_modify_item'] as $perm) $group->GrantPermission($perm);
    } else {
        // The local core's Group::RemovePermission calls a misspelled method.
        if (!$group || $group->id<=1 || $group->name!==$name) exit(2);
        $remove=$argv[1]==='personal-restrict' ? ['Manage SiteAgent Commands'] : ['Add Pages','lisetestarticles_modify_item'];
        foreach ($remove as $perm) {
            if (!$db->Execute('DELETE FROM '.$p.'group_perms WHERE group_id=? AND permission_id=?',[$group->id,CmsPermission::get_perm_id($perm)])) exit(2);
        }
    }
} elseif ($argv[1]==='second-group' && $user) {
    $group=new Group();
    $group->name=$name.'_alt';
    $group->active=true;
    if (!$group->Save()) exit(2);
    $group->GrantPermission('Use SiteAgent');
    UserOperations::get_instance()->AddMemberGroup($user->id,$group->id);
    echo (int)$group->id;
} elseif ($argv[1]==='deactivate-second' && $user) {
    $group=Group::load($db->GetOne('SELECT group_id FROM '.$p.'groups WHERE group_name=?',[$name.'_alt']));
    $group->active=false;
    if (!$group->Save()) exit(2);
} elseif ($argv[1]==='grant-create' && $user) {
    $gid=$db->GetOne('SELECT group_id FROM '.$p.'groups WHERE group_name=?',[$name]);
    Group::load($gid)->GrantPermission('Add Pages');
} elseif ($argv[1]==='grant-subjects' && $user) {
    $gid=$db->GetOne('SELECT group_id FROM '.$p.'groups WHERE group_name=?',[$name]);
    // A clean CMSMS install may not include a backup module.
    if (!$db->GetOne("SELECT permission_id FROM {$p}permissions WHERE permission_name=?",['Manage Backups'])) {
        cms_utils::get_module('SiteAgent')->CreatePermission('Manage Backups',$name);
    }
    foreach (['Modify Modules','Manage Jobs','Manage Users','Manage Backups'] as $perm) Group::load($gid)->GrantPermission($perm);
} elseif ($argv[1]==='hide-provider' && $user) {
    if ($db->GetOne('SELECT group_id FROM '.$p.'groups WHERE group_name=?',[$name.'_alt'])) exit;
    $remaining=new Group();
    $remaining->name=$name.'_alt';
    $remaining->active=true;
    if (!$remaining->Save()) exit(2);
    $remaining->GrantPermission('Use SiteAgent');
    $gid=$db->GetOne('SELECT group_id FROM '.$p.'groups WHERE group_name=?',[$name]);
    $db->Execute('UPDATE '.$p.'user_groups SET group_id=? WHERE group_id=? AND user_id=?',[$remaining->id,$gid,$user->id]);
} elseif ($argv[1]==='remove-access' && $user) {
    $db->Execute('DELETE FROM '.$p.'user_groups WHERE user_id=?',[$user->id]);
} elseif ($argv[1]==='oauth-clients-cleanup' && $user) {
    $ids=json_decode(stream_get_contents(STDIN),true);
    if (!is_array($ids) || count($ids)>4) exit(2);
    foreach ($ids as $id) {
        if (!is_string($id) || !preg_match('/^siteagent-client-[a-f0-9]{32}$/D',$id)) exit(2);
        $db->Execute("DELETE FROM {$p}module_siteagent_oauth_clients WHERE client_id=?",[$id]);
    }
} elseif ($argv[1]==='cleanup' && $user) {
    if ($db->GetOne("SELECT permission_id FROM {$p}permissions WHERE permission_name=? AND permission_text=?",['Manage Backups',$name])) {
        cms_utils::get_module('SiteAgent')->RemovePermission('Manage Backups');
    }
    $db->Execute('DELETE FROM '.$p.'user_groups WHERE user_id=? AND group_id=1',[$user->id]);
    $module=cms_utils::get_module('SiteAgent');
    if (class_exists('SiteAgentActivity')) {
        $db->Execute("DELETE FROM {$p}module_siteagent_activity WHERE user_id=?",[$user->id]);
    }
    foreach ([$name,$name.'_alt'] as $fixtureGroup) {
        $gid=$db->GetOne('SELECT group_id FROM '.$p.'groups WHERE group_name=?',[$fixtureGroup]);
        if ($gid>1) $module->RemovePreference(SiteAgentSelection::GROUP_PREFIX.$gid);
    }
    $children=$db->GetCol('SELECT content_id FROM '.$p.'content WHERE owner_id=? AND (content_alias=? OR content_name=?)',[$user->id,$name.'_child',$name.'_child']);
    foreach ($children as $child) $ops->LoadContentFromId($child)->Delete();
    $id=$db->GetOne('SELECT content_id FROM '.$p.'content WHERE owner_id=? AND content_alias=?',[$user->id,$name]);
    if ($id) $ops->LoadContentFromId($id)->Delete();
    foreach ([$name,$name.'_base'] as $templateName) {
        try { $testTemplate=CmsLayoutTemplate::load($templateName); } catch (CmsException $e) { continue; }
        if ($testTemplate && $testTemplate->get_owner_id()==$user->id) $testTemplate->delete();
    }
    $db->Execute('DELETE FROM '.$p.'module_news WHERE author_id=? AND news_data=? AND status=\'draft\'',[$user->id,$name]);
    $gid=$db->GetOne('SELECT group_id FROM '.$p.'groups WHERE group_name=?',[$name]);
    if ($gid) Group::load($gid)->Delete();
    $remaining=$db->GetOne('SELECT group_id FROM '.$p.'groups WHERE group_name=?',[$name.'_alt']);
    if ($remaining) Group::load($remaining)->Delete();
    $db->Execute('DELETE FROM '.$p.'userprefs WHERE user_id=?',[$user->id]);
    $db->Execute('DELETE FROM '.$p.'users WHERE user_id=? AND username=?',[$user->id,$name]);
}
