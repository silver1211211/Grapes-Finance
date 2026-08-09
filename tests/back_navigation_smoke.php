<?php
use App\Services\BotService;use Illuminate\Contracts\Console\Kernel;
require dirname(__DIR__).'/vendor/autoload.php';$app=require dirname(__DIR__).'/bootstrap/app.php';$app->make(Kernel::class)->bootstrap();
$reflection=new ReflectionClass(BotService::class);$service=$reflection->newInstanceWithoutConstructor();$method=$reflection->getMethod('isBackCommand');$checks=['plain'=>$method->invoke($service,'Back'),'grape'=>$method->invoke($service,'Back 🍇'),'extra_spaces'=>$method->invoke($service,' Back   🍇 '),'case_insensitive'=>$method->invoke($service,'BACK 🍇'),'reject_unrelated'=>!$method->invoke($service,'Go Back 🍇')];echo json_encode($checks,JSON_PRETTY_PRINT).PHP_EOL;exit(in_array(false,$checks,true)?1:0);
