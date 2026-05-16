<?php


namespace EasySwoole\EasySwoole;


use App\Utility\RabbitProcess;
use App\Utility\RabbitQueue;
use App\Utility\RsQueue;
use App\Utility\RsProcess;
use EasySwoole\Component\Process\Manager;
use EasySwoole\EasySwoole\AbstractInterface\Event;
use EasySwoole\EasySwoole\Swoole\EventRegister;
use EasySwoole\Queue\Driver\RedisQueue;
use App\Lib\rabbitmq\RabbitMqQueueDriver;

class EasySwooleEvent implements Event
{
    public static function initialize()
    {
        date_default_timezone_set('Asia/Shanghai');
    }

    public static function mainServerCreate(EventRegister $register)
    {
        $redisArr        = Config::getInstance()->getConf('REDIS');
        $redisConfig     = new \EasySwoole\Redis\Config($redisArr);
        $redisPoolConfig = \EasySwoole\RedisPool\RedisPool::getInstance()->register($redisConfig, 'redis');
        $redisPoolConfig->setMinObjectNum(5);

        $driver = new RedisQueue($redisConfig);
        RsQueue::getInstance($driver);
        $processConfig  =   new \EasySwoole\Component\Process\Config([
            'processName'   =>  'QueueProcess',
            'processGroup'   =>  'Queue',
            'enableCoroutine'   =>  true,
        ]);
        Manager::getInstance()->addProcess(new RsProcess($processConfig));
        $rabbitmq = new RabbitMqQueueDriver(
            Config::getInstance()->getConf('RABBITMQ.host'),
            Config::getInstance()->getConf('RABBITMQ.port'),
            Config::getInstance()->getConf('RABBITMQ.user'),
            Config::getInstance()->getConf('RABBITMQ.password'),
            Config::getInstance()->getConf('RABBITMQ.vhost')
        );
        RabbitQueue::getInstance($rabbitmq);
        $rabbitProcess  =   new \EasySwoole\Component\Process\Config();
        $rabbitProcess->setProcessGroup('RabbitMQ');//设置进程组
        $rabbitProcess->setRedirectStdinStdout(false);//是否重定向标准io
        $rabbitProcess->setPipeType($rabbitProcess::PIPE_TYPE_SOCK_DGRAM);//设置管道类型
        $rabbitProcess->setEnableCoroutine(true);//是否自动开启协程
        $rabbitProcess->setMaxExitWaitTime(3);//最大退出等待时间
        $rabbitProcess->setProcessName('RabbitMQProcess');
        Manager::getInstance()->addProcess(new RabbitProcess($rabbitProcess));

    }
}