<?php
if (!defined('CMS_VERSION')) exit;

final class SiteAgentMediaSettings
{
    const PREF = 'media_settings';
    const AREAS = [
        'images'=>['jpg','jpeg','png','webp','gif','avif'],
        'documents'=>['pdf','docx','xlsx','pptx','txt'],
        'imports'=>['csv','json','xml','txt'],
    ];
    const DEFAULTS = [
        'areas'=>['images'], 'extensions'=>['jpg','jpeg','png','webp'],
        'bytes'=>2097152, 'edge'=>0, 'move'=>true, 'delete'=>true
    ];

    public static function get()
    {
        $raw=cms_utils::get_module('SiteAgent')->GetPreference(self::PREF,'');
        if ($raw==='') return self::DEFAULTS;
        $settings=json_decode($raw,true);
        if (!is_array($settings) || array_diff_key(self::DEFAULTS,$settings)) {
            return ['areas'=>[], 'extensions'=>[]]+self::DEFAULTS;
        }
        return $settings;
    }

    public static function limit()
    {
        $cms=(int)cmsms()->GetConfig()['max_upload_size'];
        return min(self::get()['bytes'],$cms>0 ? $cms : PHP_INT_MAX,2097152);
    }

    public static function allowed($area)
    {
        $settings=self::get();
        if (!isset(self::AREAS[$area]) || !in_array($area,$settings['areas'],true)) return [];
        return array_values(array_intersect(self::AREAS[$area],$settings['extensions']));
    }

    public static function revision()
    {
        return hash('sha256',json_encode(self::get()));
    }

    public static function save($mod,$params)
    {
        if (!$mod->CheckPermission(SiteAgent::MANAGE) || !isset($params['media_complete']) ||
            ($params['media_revision'] ?? '')!==self::revision()) return false;
        $settings=[];
        $choices=['areas'=>array_keys(self::AREAS),'extensions'=>array_unique(array_merge(...array_values(self::AREAS)))];
        foreach ($choices as $key=>$valid) {
            $values=$params['media_'.$key] ?? [];
            if (!is_array($values)) return false;
            foreach ($values as $v) if (!in_array($v,$valid,true)) return false;
            $settings[$key]=array_values(array_intersect($valid,$values));
        }
        foreach (['bytes'=>[1,2097152],'edge'=>[0,4096]] as $key=>[$min,$max]) {
            $value=filter_var($params['media_'.$key] ?? null,FILTER_VALIDATE_INT);
            if ($value===false || $value<$min || $value>$max) return false;
            $settings[$key]=$value;
        }
        foreach (['move','delete'] as $key) $settings[$key]=($params['media_'.$key] ?? '')==='1';
        $mod->SetPreference(self::PREF,json_encode($settings));
        return true;
    }
}
