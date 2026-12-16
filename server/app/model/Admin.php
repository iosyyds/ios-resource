<?php
declare(strict_types=1);

namespace app\model;

use think\Model;

/**
 * 管理员模型
 *
 * @property int    $id
 * @property string $username
 * @property string $password
 * @property string $nickname
 * @property string $last_login_at
 * @property string $last_login_ip
 * @property string $created_at
 * @property string $updated_at
 */
class Admin extends Model
{
    protected $name = 'admins';

    protected $autoWriteTimestamp = false;

    // 密码绝不随模型输出
    protected $hidden = ['password'];
}
