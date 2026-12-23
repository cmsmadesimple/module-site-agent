<?php
if (!defined('CMS_VERSION')) exit;

/** Only pass user-safe messages and details to MCP clients. */
final class SiteAgentToolError extends DomainException
{
    private $reason;
    private $details;

    public function __construct($reason,$message,array $details=[])
    {
        parent::__construct($message);
        $this->reason=$reason;
        $this->details=$details;
    }

    public static function response(DomainException $e)
    {
        $error=['code'=>$e instanceof self ? $e->reason : 'REQUEST_REJECTED',
            'message'=>$e->getMessage(),'details'=>(object)($e instanceof self ? $e->details : [])];
        return ['isError'=>true,'content'=>[['type'=>'text','text'=>$error['message']]],
            'structuredContent'=>['success'=>false,'error'=>$error]];
    }
}
