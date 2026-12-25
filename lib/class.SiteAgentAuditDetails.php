<?php
if (!defined('CMS_VERSION')) exit;

/** Only completed operations reach this projection. No raw command output is serialized. */
final class SiteAgentAuditDetails
{
    const MAX_BYTES=2048;
    private const FLAGS=['active','show_in_menu','cachable','secure','searchable','disable_wysiwyg','wants_children'];
    private const IDS=['parent_id','template_id','design_id','category_id'];
    private const STATES=['draft','published','pending','archived','active','inactive'];

    // Bound the encoded record, including JSON escaping. Never truncate a value or a JSON document.
    private static function encode(array $changes)
    {
        if (!$changes) return null;
        $json=json_encode($changes,JSON_UNESCAPED_SLASHES);
        return is_string($json) && strlen($json)<=self::MAX_BYTES ? $json : null;
    }

    private static function label($text)
    {
        // Only short plain labels. Skip markup, addresses, opaque strings and credential-like values.
        if (!is_string($text) || !preg_match("~^[\p{L}\p{M}\p{N} .,'’&()_+!-]{1,120}$~uD",$text) ||
            preg_match('/[a-z0-9_-]{24}|\d{7}|password|secret|token|bearer|api[ _-]?key|credential|private[ _-]?key/i',$text)) {
            return null;
        }
        return $text;
    }

    private static function textChange($field,$old,$new)
    {
        if ($old===$new) return [];
        $before=self::label($old);
        $after=self::label($new);
        if ($before!==null && $after!==null) {
            $change=[$field=>[$before,$after]];
            // Leave room for typed changes even when both labels need Unicode escapes.
            if (strlen(json_encode($change))<=1200) return $change;
        }
        return [$field.'_chars'=>[mb_strlen((string)$old),mb_strlen((string)$new)]];
    }

    private static function page(array $before,array $after)
    {
        $changes=[];
        foreach (array_merge(self::FLAGS,self::IDS) as $key) {
            $old=$before[$key] ?? null;
            $new=$after[$key] ?? null;
            if ($old!==$new && (is_bool($old) || is_int($old) || $old===null) &&
                (is_bool($new) || is_int($new) || $new===null)) $changes[$key]=[$old,$new];
        }
        foreach (['body_html','metadata','pagedata'] as $key) {
            if ($before[$key]!==$after[$key]) {
                $changes[$key.'_chars']=[mb_strlen($before[$key]),mb_strlen($after[$key])];
            }
        }
        if ($before['content_blocks']!==$after['content_blocks']) {
            // Block names and contents may contain private information.
            $count=static fn($blocks)=>array_sum(array_map('mb_strlen',$blocks));
            $changes['block_chars']=[$count($before['content_blocks']),$count($after['content_blocks'])];
        }
        if ($before['title']!==$after['title']) {
            $changes+=$before['type']==='content'
                ? self::textChange('title',$before['title'],$after['title'])
                : ['title_chars'=>[mb_strlen($before['title']),mb_strlen($after['title'])]];
        }
        if ($before['revision']!==$after['revision'] && ($changes || $before['menu_text']!==$after['menu_text']
            || $before['alias']!==$after['alias'] || $before['page_url']!==$after['page_url'])) {
            $changes['revision']=[substr($before['revision'],0,12),substr($after['revision'],0,12)];
        }
        return $changes;
    }

    public static function native($name,array $before,$value,array $media)
    {
        switch ($name) {
        case 'pages_create':
            return self::encode(['record_id'=>[null,(int)$value['id']]]);
        case 'pages_delete':
            $changes=['record_id'=>[(int)$value['id'],null]];
            $title=self::label($value['title']);
            if ($title!==null) $changes['title']=[$title,null];
            break;
        case 'pages_edit':
            $changes=self::page($before,$value);
            break;
        case 'pages_update':
        case 'settings_update':
            if (!isset($before['value'])) return null;
            $saved=$name==='settings_update' ? cms_siteprefs::get('sitename') : $before['saved'];
            $changes=self::textChange($name==='pages_update' ? 'title' : 'sitename',$before['value'],$saved);
            break;
        case 'media_upload':
        case 'media_upload_image':
            if (!$media) return null; // A chunk still in staging.
            $changes=['file_type'=>[null,$media['mime']],'file_bytes'=>[null,(int)$media['bytes']]];
            $file=self::label(basename($media['path']));
            if ($file!==null) $changes['filename']=[null,$file];
            break;
        case 'media_move':
            $from=self::label(basename($media['path']));
            $to=self::label(basename($value['path']));
            if ($from===null || $to===null || $from===$to) return null;
            $changes=['filename'=>[$from,$to]];
            break;
        case 'media_delete':
            $file=self::label(basename($value['deleted']));
            $changes=$file===null ? [] : ['filename'=>[$file,null]];
            break;
        default:
            return null;
        }
        return self::encode($changes);
    }

    /** Optional, dependency-free contract for a module command that just committed a write. */
    public static function provider($command,$name,array $args)
    {
        if (!method_exists($command,'getSiteAgentAuditDetails') || !is_callable([$command,'getSiteAgentAuditDetails']) ||
            SiteAgentCommandCatalog::readOnly($name) || !empty($args['preview']) || !empty($args['dry-run']) ||
            !empty($args['dry_run'])) return null;

        $level=ob_get_level();
        ob_start();
        try {
            $data=$command->getSiteAgentAuditDetails();
        } catch (Throwable $e) {
            return null;
        } finally {
            while (ob_get_level()>$level && ob_end_clean()) {}
        }
        if (!is_array($data) || !is_int($data['id'] ?? null) || $data['id']<1) return null;
        $id=$data['id'];
        if (!is_string($data['operation'] ?? null)) return null;
        switch ($data['operation']) {
        case 'create': return self::encode(['record_id'=>[null,$id]]);
        case 'delete': return self::encode(['record_id'=>[$id,null]]);
        case 'edit': break;
        default: return null;
        }
        $changes=[];
        if (!is_array($data['changes'] ?? null)) return null;
        foreach (array_merge(self::FLAGS,self::IDS,['status']) as $field) {
            $pair=$data['changes'][$field] ?? null;
            if (!is_array($pair) || !array_is_list($pair) || count($pair)!==2 || $pair[0]===$pair[1]) continue;
            foreach ($pair as $value) {
                if ($field==='status') {
                    if (!in_array($value,self::STATES,true)) continue 2;
                } elseif (in_array($field,self::FLAGS,true)) {
                    if (!is_bool($value)) continue 2;
                } elseif (!is_int($value) || $value < -1) continue 2;
            }
            $changes[$field]=$pair;
        }
        return $changes ? self::encode(['record_id'=>[$id,$id]]+$changes) : null;
    }
}
