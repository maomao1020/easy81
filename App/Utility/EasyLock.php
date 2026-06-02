<?php
// +----------------------------------------------------------------------
// | File：EasySwooleLock.php
// +----------------------------------------------------------------------
// | Created：2026/5/19 15:23
// +----------------------------------------------------------------------
// | Description：
// +----------------------------------------------------------------------
// | Author: zhangjian <83680989@qq.com>
// +----------------------------------------------------------------------
namespace App\Utility;

use EasySwoole\Component\Timer;
use EasySwoole\RedisPool\RedisPool;
use Swoole\Coroutine;

class EasyLock
{
    private string $lockKey;
    private string $token;
    private int $expire; // 默认锁过期时间（秒）
    private ?int $timerId = null;

    public function __construct(string $lockKey, int $expire = 6)
    {
        $this->lockKey = $lockKey;
        $this->expire  = $expire;
        $this->token   = uniqid('', true); // 唯一标识，防止误删
    }

    /**
     * 加锁并启动看门狗
     */
    public function lock(): bool
    {
        // 从连接池获取 Redis 实例
        $redis = RedisPool::defer('redis');

        // NX: 不存在才设置；EX: 设置过期时间（秒）
        $isLocked = $redis->set($this->lockKey, $this->token, ['NX', 'EX' => $this->expire]);

        if ($isLocked) {
            $this->startWatchDog(); // 加锁成功，启动看门狗异步定时器
            return true;
        }

        return false;
    }

    /**
     * 看门狗核心：异步定时器续约
     */
    private function startWatchDog(): void
    {
        // 计算续约间隔时间（毫秒）：通常为过期时间的 1/3
        $intervalMs = (int)(($this->expire * 1000) / 3);

        // 使用 EasySwoole 封装的 Timer 组件，完全异步非阻塞
        $this->timerId = Timer::getInstance()->loop($intervalMs, function () {

            // 【核心注意点】Timer 的回调函数在原生 Swoole 事件中触发，必须新建协程环境来安全使用 Redis 连接池
            Coroutine::create(function () {
                $childRedis = RedisPool::defer('redis');

                // 使用 Lua 脚本确保原子性：只有锁未变动且属于当前线程时才续期
                // $lua = '
                //     if redis.call("get", KEYS) == ARGV then
                //         return redis.call("expire", KEYS, ARGV)
                //     else
                //         return 0
                //     end
                // ';
                $luaScript = <<<LUA
                    local key = KEYS[1]
                    local val = ARGV[1]
                    local expire = ARGV[2]
                    if redis.call("get", key) == val then
                        return redis.call("expire",key,expire)
                    else
                        return 0
                    end
                LUA;
                // 调用 Lua 脚本进行续命
                $res = $childRedis->rawCommand(['EVAL', $luaScript, 1, $this->lockKey, $this->token, $this->expire]);
                echo sprintf('%s %s', Coroutine::getCid(), $childRedis->ttl($this->lockKey));

                if ($res === 1) {
                    // 实际生产环境建议对接 EasySwoole 的 Logger 组件
                    echo "[EasySwoole看门狗] 锁 {$this->lockKey} 续约成功，延长至 {$this->expire} 秒\n";
                } else {
                    echo "[EasySwoole看门狗] 锁已失效或已被手工释放，停止续约\n";
                    $this->stopWatchDog();
                }
            });
        });
    }

    /**
     * 停止看门狗
     */
    private function stopWatchDog(): void
    {
        if ($this->timerId !== null) {
            echo "[EasySwoole看门狗] 停止\n";
            Timer::getInstance()->clear($this->timerId);
            $this->timerId = null;
        }
    }

    /**
     * 释放锁
     */
    public function unlock(): bool
    {
        // 1. 首先清除定时器
        $this->stopWatchDog();

        // 2. 使用 Lua 脚本原子性删除锁，防止误删他人锁
        $redis     = RedisPool::defer('redis');
        $lua       = '
            if redis.call("get", KEYS) == ARGV then
                return redis.call("del", KEYS)
            else
                return 0
            end
        ';
        $luaScript = <<<LUA
                    local key = KEYS[1]
                    local val = ARGV[1]
                    if redis.call("get", key) == val then
                        return redis.call("del",key)
                    else
                        return 0
                    end
                LUA;

        return (bool)$redis->rawCommand(['EVAL', $luaScript, 1, $this->lockKey, $this->token]);
    }
}