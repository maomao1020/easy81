<?php


namespace EasySwoole\EasySwoole;


use App\Mqtt\MqttParser;
use App\Utility\RsProcess;
use App\Utility\RsQueue;
use EasySwoole\Component\Process\Manager;
use EasySwoole\EasySwoole\AbstractInterface\Event;
use EasySwoole\EasySwoole\Swoole\EventRegister;
use EasySwoole\Queue\Driver\RedisQueue;
use Swoole\Server;
use Yurun\Nacos\Client;
use Yurun\Nacos\ClientConfig;

class EasySwooleEvent implements Event
{
    public static function initialize()
    {
        date_default_timezone_set('Asia/Shanghai');
        // $arr    = Config::getInstance()->getConf('NACOS');
        // $config = new ClientConfig([
        //     'host'                => $arr['host'], // 主机名
        //     'port'                => 8848, // 端口号
        //     'prefix'              => '/', // 前缀
        //     'username'            => '', // 用户名
        //     'password'            => '', // 密码
        //     'timeout'             => 60000, // 网络请求超时时间，单位：毫秒
        //     'ssl'                 => false, // 是否使用 ssl(https) 请求
        //     'authorizationBearer' => false, // 是否使用请求头 Authorization: Bearer {accessToken} 方式传递 Token，旧版本 Nacos 需要设为 true
        //     'maxConnections'      => 16, // 连接池最大连接数
        //     'poolWaitTimeout'     => 30, // 连接池获取连接等待超时时间
        //     // 自定义配置处理器，把字符串配置值转换为任意类型（比如数组），可以覆盖默认的处理
        //     'configParser'        => [
        //         // 类型名称 => 闭包(字符串配置值): 任意类型
        //         'json' => static fn (string $value): array => json_decode($value, true),
        //     ],
        // ]);
        // $client = new Client($config);
        // $result = $client->config->get($arr['dataId'], $arr['group']);
        // var_dump($result);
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
        $mqttServer =   ServerManager::getInstance()->getSwooleServer()->addlistener('0.0.0.0', 2883, SWOOLE_TCP);
        $mqttServer->set([
            'open_mqtt_protocol' => true,
            'package_max_length' => 1024 * 1024 * 4,
        ]);
        $mqttServer->on('receive', function (Server $server, int $fd, int $reactorId, string $data) {
            MqttParser::handle($server, $fd, $data);
        });
        // $rabbitmq = new RabbitMqQueueDriver(
        //     Config::getInstance()->getConf('RABBITMQ.host'),
        //     Config::getInstance()->getConf('RABBITMQ.port'),
        //     Config::getInstance()->getConf('RABBITMQ.user'),
        //     Config::getInstance()->getConf('RABBITMQ.password'),
        //     Config::getInstance()->getConf('RABBITMQ.vhost')
        // );
        // RabbitQueue::getInstance($rabbitmq);
        // $rabbitProcess  =   new \EasySwoole\Component\Process\Config();
        // $rabbitProcess->setProcessGroup('RabbitMQ');//设置进程组
        // $rabbitProcess->setRedirectStdinStdout(false);//是否重定向标准io
        // $rabbitProcess->setPipeType($rabbitProcess::PIPE_TYPE_SOCK_DGRAM);//设置管道类型
        // $rabbitProcess->setEnableCoroutine(true);//是否自动开启协程
        // $rabbitProcess->setMaxExitWaitTime(3);//最大退出等待时间
        // $rabbitProcess->setProcessName('RabbitMQProcess');
        // Manager::getInstance()->addProcess(new RabbitProcess($rabbitProcess));

    }
}