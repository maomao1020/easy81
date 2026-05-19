<?php


namespace App\HttpController;


use App\Lib\rabbitmq\MqJob;
use App\Utility\RabbitQueue;
use App\Utility\RsQueue;
use EasySwoole\Component\Timer;
use EasySwoole\EasySwoole\Config;
use EasySwoole\Http\AbstractInterface\Controller;
use EasySwoole\Queue\Job;

class Index extends Controller
{

    public function index()
    {
        \EasySwoole\RedisPool\RedisPool::invoke(function (\EasySwoole\Redis\Redis $redis) {
            $redis->set('T', time());
        },'redis');
        Timer::getInstance()->loop(3000, function () {
            $job = new Job();
            $job->setJobData(['time' => \time()]);
            RsQueue::getInstance()->producer('redis')->push($job);

            // $job = new MqJob();
            // $job->setJobData('composer hello word'.date('Y-m-d H:i:s', time()));
            // RabbitQueue::getInstance()->producer()->setConfig(
            //     Config::getInstance()->getConf('QUEUE.exchange'),
            //     Config::getInstance()->getConf('QUEUE.routeKey'),
            //     Config::getInstance()->getConf('QUEUE.type'),
            //     Config::getInstance()->getConf('QUEUE.queue')
            // )->push($job);
        });
        $this->response()->write(PHP_VERSION);
    }

    function test()
    {
        $this->response()->write('this is test');
    }

    protected function actionNotFound(?string $action)
    {
        $this->response()->withStatus(404);
        $file = EASYSWOOLE_ROOT.'/vendor/easyswoole/easyswoole/src/Resource/Http/404.html';
        if(!is_file($file)){
            $file = EASYSWOOLE_ROOT.'/src/Resource/Http/404.html';
        }
        $this->response()->write(file_get_contents($file));
    }
}