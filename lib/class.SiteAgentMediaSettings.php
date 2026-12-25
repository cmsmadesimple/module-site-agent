<?php
if (!defined('CMS_VERSION')) exit;

final class SiteAgentMediaSettings
{
    const PREF = 'media_settings';
    const MAX_BYTES = 2 * 1024 * 1024;
    private const UNITS = ['KB'=>1024, 'MB'=>1048576];
    const AREAS = [
        'images'=>['jpg','jpeg','png','webp','gif','avif'],
        'documents'=>['pdf','docx','xlsx','pptx','txt'],
        'imports'=>['csv','json','xml','txt'],
    ];
    const DEFAULTS = [
        'areas'=>['images'], 'extensions'=>['jpg','jpeg','png','webp'],
        'bytes'=>self::MAX_BYTES, 'edge'=>0, 'move'=>true, 'delete'=>true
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
        return min(self::get()['bytes'],$cms>0 ? $cms : PHP_INT_MAX,self::MAX_BYTES);
    }

    /** Keep existing byte limits exact when a settings form is saved unchanged. */
    public static function displaySize($bytes)
    {
        $mb=round($bytes/self::UNITS['MB'],3);
        if ($mb>=1 && (int)round($mb*self::UNITS['MB'])===$bytes) {
            return ['value'=>$mb,'unit'=>'MB'];
        }
        // Four decimal places in KB are precise enough to round back to any whole byte.
        return ['value'=>round($bytes/self::UNITS['KB'],4),'unit'=>'KB'];
    }

    private static function uploadBytes($size,$unit)
    {
        if (!is_string($unit) || !isset(self::UNITS[$unit]) || !is_string($size) ||
            !preg_match('/^(?:[0-9]+(?:\.[0-9]+)?|\.[0-9]+)$/D',$size)) return false;
        $bytes=(float)$size*self::UNITS[$unit];
        if ($bytes>self::MAX_BYTES || round($bytes)<1) return false;
        return (int)round($bytes);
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
        if (!$mod->CheckPermission(SiteAgent::MANAGE) || !isset(SiteAgentSelection::accessGroups((int)get_userid())[1]) ||
            !isset($params['media_complete']) ||
            ($params['media_revision'] ?? '')!==self::revision()) return false;
        $settings=[];
        $choices=['areas'=>array_keys(self::AREAS),'extensions'=>array_unique(array_merge(...array_values(self::AREAS)))];
        foreach ($choices as $key=>$valid) {
            $values=$params['media_'.$key] ?? [];
            if (!is_array($values)) return false;
            foreach ($values as $v) if (!in_array($v,$valid,true)) return false;
            $settings[$key]=array_values(array_intersect($valid,$values));
        }
        $settings['bytes']=self::uploadBytes($params['media_size'] ?? null,$params['media_unit'] ?? null);
        $settings['edge']=filter_var($params['media_edge'] ?? null,FILTER_VALIDATE_INT);
        if ($settings['bytes']===false || $settings['edge']===false || $settings['edge']<0 || $settings['edge']>4096) return false;
        foreach (['move','delete'] as $key) $settings[$key]=($params['media_'.$key] ?? '')==='1';
        $mod->SetPreference(self::PREF,json_encode($settings));
        return true;
    }
}
