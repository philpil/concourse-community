<?php
declare(strict_types=1);
namespace Concourse\Plugins;
interface Plugin { public function register(Context $context):void; }
