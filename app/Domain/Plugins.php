<?php
declare(strict_types=1);
namespace Concourse\Domain;
use Concourse\App;
final class Plugins
{
    public function __construct(private readonly App $app){}
    public function register():void
    {
        $a=$this->app;
        $a->route('GET','/api/admin/plugins',fn():array=>['api_version'=>\Concourse\Plugins\Manager::API_VERSION,'items'=>$a->plugins->listing()],'admin:system');
        $a->route('PATCH','/api/admin/plugins/([a-zA-Z0-9-]+)',function(array $b,array $p)use($a):array{$a->plugins->save($p[0],$b);return ['ok'=>true];},'admin:system');
    }
}
