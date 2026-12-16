<?php
// +----------------------------------------------------------------------
// | think-swoole 配置
// +----------------------------------------------------------------------

return [
    'http'       => [
        'enable'     => true,
        'host'       => env('SWOOLE_HOST', '127.0.0.1'),
        'port'       => (int) env('SWOOLE_PORT', 9501),
        'worker_num' => (int) env('SWOOLE_WORKER_NUM', 2),
        'options'    => [
            'log_file'           => runtime_path() . 'swoole.log',
            'pid_file'           => runtime_path() . 'swoole.pid',
            'max_request'        => 10000,
            'package_max_length' => 10 * 1024 * 1024,
            'buffer_output_size' => 4 * 1024 * 1024,
            'enable_coroutine'   => true,
            'reload_async'       => true,
            'max_wait_time'      => 5,
        ],
    ],
    'websocket'  => [
        'enable' => false,
    ],
    'rpc'        => [
        'server' => [
            'enable' => false,
        ],
        'client' => [],
    ],
    'queue'      => [
        'enable'  => false,
        'workers' => [],
    ],
    // 热更新仅建议在开发环境开启
    'hot_update' => [
        'enable'  => false,
        'name'    => ['*.php'],
        'include' => [app_path()],
        'exclude' => [],
    ],
    // 连接池（常驻进程下复用数据库/缓存连接）
    'pool'       => [
        'db'    => [
            'enable'        => true,
            'max_active'    => 10,
            'max_wait_time' => 5,
        ],
        'cache' => [
            'enable'        => true,
            'max_active'    => 3,
            'max_wait_time' => 5,
        ],
    ],
    'ipc'        => [
        'type' => 'unix_socket',
    ],
    'lock'       => [
        'enable' => false,
    ],
    'tables'     => [],
    'concretes'  => [],
    'resetters'  => [],
    'instances'  => [],
    'services'   => [],
];
