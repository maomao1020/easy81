<?php
// +----------------------------------------------------------------------
// | File：MqJob.php
// +----------------------------------------------------------------------
// | Created：2026/5/16 11:41
// +----------------------------------------------------------------------
// | Description：
// +----------------------------------------------------------------------
// | Author: zhangjian <83680989@qq.com>
// +----------------------------------------------------------------------
namespace  App\Lib\rabbitmq;
use EasySwoole\Queue\Job;

class MqJob extends Job
{
    protected $exchange = '';  //交换器名称
    protected $routingKey = '';  //路由和绑定队列名称
    protected $mqType = 'direct';  //交换器类型
    protected $queueName = '';  //队列名称

    public function __construct($exchange = '', $routingKey = '', $mqType = 'direct', $queueName = '')
    {
        $this->exchange = $exchange;
        $this->routingKey = $routingKey;
        $this->mqType = $mqType;
        $this->queueName = $queueName;
    }

    public function setExchange($exchange)
    {
        return $this->exchange = $exchange;
    }

    public function setRoutingKey($routingKey)
    {
        return $this->routingKey = $routingKey;
    }

    public function setMqType($mqType)
    {
        return $this->mqType = $mqType;
    }

    public function setQueueName($queueName)
    {
        return $this->queueName = $queueName;
    }

    public function getExchange(): string
    {
        return $this->exchange;
    }

    public function getRoutingKey(): string
    {
        return $this->routingKey;
    }

    public function getMqType(): string
    {
        return $this->mqType;
    }

    public function getQueueName(): string
    {
        return $this->queueName;
    }
}