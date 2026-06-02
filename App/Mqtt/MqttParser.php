<?php
// +----------------------------------------------------------------------
// | File：MqttParser.php
// +----------------------------------------------------------------------
// | Created：2026/6/1 9:52
// +----------------------------------------------------------------------
// | Description：
// +----------------------------------------------------------------------
// | Author: zhangjian <83680989@qq.com>
// +----------------------------------------------------------------------
namespace App\Mqtt;
use EasySwoole\EasySwoole\Logger;
use Simps\MQTT\Protocol\ProtocolInterface;
use Simps\MQTT\Protocol\Types;
use Simps\MQTT\Protocol\V5 as Protocol;
use Swoole\Server;

class MqttParser
{
    /**
     * 统一处理接收到的数据
     */
    public static function handle(Server $server, int $fd, string $data)
    {
        try {
            // 1. 使用 simps/mqtt 解包原始二进制数据
            echo "Raw Data (Hex): " . bin2hex($data) . PHP_EOL;
            echo "Raw Data (String): " . substr($data, 0, 50) . PHP_EOL;
            $payload = Protocol::unpack($data);
            Logger::getInstance()->error(var_export($payload, true));
            if (!is_array($payload) || !isset($payload['type'])) {
                return;
            }
            // 2. 根据报文类型分发业务
            switch ($payload['type']) {
                // 客户端请求连接
                case Types::CONNECT:
                    self::onConnect($server, $fd, $payload);
                    break;

                // 客户端订阅主题
                case Types::SUBSCRIBE:
                    self::onSubscribe($server, $fd, $payload);
                    break;

                // 客户端发布消息
                case Types::PUBLISH:
                    self::onPublish($server, $fd, $payload);
                    break;
                // 取消订阅
                case Types::UNSUBSCRIBE:
                    self::unSubscribe($server, $fd, $payload);
                    break;
                // 客户端心跳请求
                case Types::PINGREQ:
                    $ack = Protocol::pack(['type' => Types::PINGRESP]);
                    $server->send($fd, $ack);
                    break;

                // 客户端主动断开
                case Types::DISCONNECT:
                    $server->close($fd);
                    break;
            }
        } catch (\Throwable $e) {
            // 记录错误日志，并断开异常连接
            echo "MQTT Error: " . $e->getMessage() . PHP_EOL;
            $server->close($fd);
        }
    }

    /**
     * 连接
     * @param Server $server
     * @param int $fd
     * @param array $payload
     * @return void
     */
    private static function onConnect(Server $server, int $fd, array $payload)
    {
        // 可以在这里进行客户端身份鉴权：
        // $username = $payload['user_name'] ?? '';
        // $password = $payload['password'] ?? '';

        // 响应连接成功 (CONNACK)
        $protocolLevel = $payload['protocol_level'] ?? 4;
        if ($protocolLevel === ProtocolInterface::MQTT_PROTOCOL_LEVEL_5_0) {
            // MQTT v5.0 响应格式：必须使用 code 且推荐带上属性
            $ack = Protocol::pack([
                'type' => Types::CONNACK,
                'code' => 0,          // v5 允许直接传 code，但在内部打包时如果是 CONNACK 会转换，最稳妥的是：
                'reason_code' => 0,   // 部分旧版本 simps 依赖 reason_code
                'session_present' => 0,
                'properties' => []    // v5 必须提供属性数组，哪怕为空
            ]);
        } else {
            // MQTT v3.1.1 响应格式
            $ack = Protocol::pack([
                'type' => Types::CONNACK,
                'code' => 0,
                'session_present' => 0
            ]);
        }
        $server->send($fd, $ack);
    }

    /**
     * 添加订阅
     * @param Server $server
     * @param int $fd
     * @param array $payload
     * @return void
     */
    private static function onSubscribe(Server $server, int $fd, array $payload)
    {
        $topics = $payload['topics'] ?? [];
        $redis = \EasySwoole\RedisPool\RedisPool::defer('redis');
        $ackPayload = [];
        foreach ($topics as $topic => $qos) {
            $redis->sAdd("mqtt:topic:{$topic}", (string)$fd);
            $redis->sAdd("mqtt:fd:{$fd}", $topic);
            $ackPayload[] = is_array($qos) ? (int)($qos['qos'] ?? 0) : (int)$qos;
        }

        $ack = Protocol::pack([
            'type' => Types::SUBACK,
            'message_id' => $payload['message_id'],
            'codes' => $ackPayload, // 批量订阅状态码
            'properties' => [] // 如果有 v5 属性可填，没有请保留空数组
        ]);
        $server->send($fd, $ack);
    }

    private static function onPublish(Server $server, int $fd, array $payload)
    {
        $topic = $payload['topic'];
        // 如果客户端投递的是 QoS 1，需要向客户端发送确认
        if ($payload['qos'] === 1) {
            $ack = Protocol::pack([
                'type' => Types::PUBACK,
                'message_id' => $payload['message_id'],
            ]);
            $server->send($fd, $ack);
        }
        $redis = \EasySwoole\RedisPool\RedisPool::defer('redis');
        $fds = $redis->sMembers("mqtt:topic:{$topic}");
        var_export($fds);
        if (!empty($fds)) {
            // 广播时可以统一降低到 v3 规范发送，或者保持全员兼容
            $publishPacket = Protocol::pack([
                'type' => Types::PUBLISH,
                'topic' => $topic,
                'message' => 'Hi，张健',
                'dup' => 0,
                'qos' => 0,
                'retain' => 0,
                'message_id' => rand(1, 1000)
            ]);

            foreach ($fds as $subFd) {
                $subFd = (int)$subFd;
                if ($subFd !== $fd && $server->exist($subFd)) {
                    $server->send($subFd, $publishPacket);
                }
            }
        }

        // 消息广播给订阅了 $payload['topic'] 的其他客户端
        // $subFds = Redis::get('mqtt:topic:' . $payload['topic']);
        // foreach ($subFds as $subFd) { ... 发送 PUBLISH 报文 ... }
    }

    /**
     * 取消订阅
     * @param Server $server
     * @param int $fd
     * @param array $payload
     * @return void
     */
    private static function unSubscribe(Server $server, int $fd, array $payload)
    {
        $topics = $payload['topics'] ?? [];
        $ackPayload = [];
        foreach ($topics as $topic) {
            // ③ MQTT v5.0 的 UNSUBACK 需要对每个主题返回一个原因码（0x00 代表成功）
            $ackPayload[] = 0;
        }
        $ack = Protocol::pack([
            'type' => Types::UNSUBACK,
            'message_id' => $payload['message_id'],
            'codes' => $ackPayload,
            'properties' => []
        ]);
        $server->send($fd, $ack);
    }
}