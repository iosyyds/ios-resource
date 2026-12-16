<?php
declare(strict_types=1);

namespace app\controller\api\admin;

use app\BaseController;
use app\model\Admin;
use app\service\Token;
use think\facade\Cache;
use think\response\Json;

/**
 * 后台：登录 / 当前账号 / 修改密码
 */
class Auth extends BaseController
{
    private const MAX_ATTEMPTS = 5;
    private const LOCK_SECONDS = 600;

    public function login(): Json
    {
        $data     = $this->payload();
        $username = trim((string) ($data['username'] ?? ''));
        $password = (string) ($data['password'] ?? '');

        if ($username === '' || $password === '') {
            return $this->fail('请输入账号和密码');
        }

        $ip      = (string) $this->request->ip();
        $failKey = 'login_fail_' . md5($ip . '|' . strtolower($username));
        $fails   = (int) Cache::get($failKey, 0);

        if ($fails >= self::MAX_ATTEMPTS) {
            return $this->fail('尝试次数过多，请 10 分钟后再试', 429, 429);
        }

        $admin = Admin::where('username', $username)->find();
        if (!$admin || !password_verify($password, (string) $admin->password)) {
            Cache::set($failKey, $fails + 1, self::LOCK_SECONDS);
            return $this->fail('账号或密码错误');
        }

        Cache::delete($failKey);

        $now = date('Y-m-d H:i:s');
        $admin->last_login_at = $now;
        $admin->last_login_ip = $ip;
        $admin->updated_at    = $now;
        $admin->save();

        return $this->ok([
            'token' => Token::issue((int) $admin->id),
            'expires_in' => Token::TTL,
            'admin' => [
                'id'       => (int) $admin->id,
                'username' => (string) $admin->username,
                'nickname' => (string) $admin->nickname,
            ],
        ], '登录成功');
    }

    public function me(): Json
    {
        $current = $this->admin();
        $admin   = Admin::find($current['id'] ?? 0);

        if (!$admin) {
            return $this->fail('账号不存在', 401, 401);
        }

        return $this->ok([
            'admin' => [
                'id'            => (int) $admin->id,
                'username'      => (string) $admin->username,
                'nickname'      => (string) $admin->nickname,
                'last_login_at' => $admin->last_login_at,
                'last_login_ip' => $admin->last_login_ip,
            ],
        ]);
    }

    public function password(): Json
    {
        $current = $this->admin();
        $data    = $this->payload();
        $old     = (string) ($data['old_password'] ?? '');
        $new     = (string) ($data['new_password'] ?? '');

        if (strlen($new) < 8) {
            return $this->fail('新密码至少 8 位');
        }
        if (strlen($new) > 64) {
            return $this->fail('新密码不能超过 64 位');
        }

        $admin = Admin::find($current['id'] ?? 0);
        if (!$admin || !password_verify($old, (string) $admin->password)) {
            return $this->fail('原密码不正确');
        }

        $admin->password   = password_hash($new, PASSWORD_DEFAULT);
        $admin->updated_at = date('Y-m-d H:i:s');
        $admin->save();

        return $this->ok(null, '密码修改成功，请重新登录');
    }
}
