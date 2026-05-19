<?php
// +----------------------------------------------------------------------
// | File：QueueProcess.php
// +----------------------------------------------------------------------
// | Created：2026/5/16 10:46
// +----------------------------------------------------------------------
// | Description：
// +----------------------------------------------------------------------
// | Author: zhangjian <83680989@qq.com>
// +----------------------------------------------------------------------
namespace App\Utility;

use EasySwoole\Component\Process\AbstractProcess;
use EasySwoole\Queue\Job;
use Swoole\Process;

class RsProcess extends AbstractProcess
{
    protected function run($arg)
    {
        RsQueue::getInstance()->consumer('redis')->listen(function (Job $job) use ($arg) {
            var_dump($job->getJobData());
        });
    }
}