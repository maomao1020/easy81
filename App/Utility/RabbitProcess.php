<?php
// +----------------------------------------------------------------------
// | File：RabbitProcess.php
// +----------------------------------------------------------------------
// | Created：2026/5/16 11:58
// +----------------------------------------------------------------------
// | Description：
// +----------------------------------------------------------------------
// | Author: zhangjian <83680989@qq.com>
// +----------------------------------------------------------------------
namespace App\Utility;

use EasySwoole\Component\Process\AbstractProcess;
use EasySwoole\EasySwoole\Config;
use App\Lib\rabbitmq\MqJob;

class RabbitProcess extends AbstractProcess
{
    protected function run($arg)
    {
        RabbitQueue::getInstance()->refreshConnect()->consumer()->setConfig(
            Config::getInstance()->getConf('QUEUE.exchange'),
            Config::getInstance()->getConf('QUEUE.routeKey'),
            Config::getInstance()->getConf('QUEUE.type'),
            Config::getInstance()->getConf('QUEUE.queue'),
        )->listen(function (MqJob $job){
            var_dump($job->getJobData());
        });
    }
}