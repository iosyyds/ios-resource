<?php
// +----------------------------------------------------------------------
// | HTTP 入口文件（php-fpm / 内置服务器）
// | 生产环境由 think-swoole 接管，本文件同样可用于 php think run 本地调试
// +----------------------------------------------------------------------

namespace think;

require __DIR__ . '/../vendor/autoload.php';

$http = (new App())->http;

$response = $http->run();

$response->send();

$http->end($response);
