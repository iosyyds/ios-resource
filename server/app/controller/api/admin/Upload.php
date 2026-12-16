<?php
declare(strict_types=1);

namespace app\controller\api\admin;

use app\BaseController;
use think\response\Json;

/**
 * 后台：图片上传（封面 / 正文配图）
 * 保存到 public/uploads/YYYYMM/，由 Nginx 直接提供 /uploads/ 访问
 */
class Upload extends BaseController
{
    private const MAX_SIZE = 5 * 1024 * 1024; // 5MB
    private const ALLOWED  = ['jpg', 'jpeg', 'png', 'gif', 'webp'];

    public function upload(): Json
    {
        $file = $this->request->file('file');
        if (!$file) {
            return $this->fail('请选择要上传的图片（字段名 file）');
        }

        if (!$file->isValid()) {
            return $this->fail('文件上传失败，请重试');
        }

        $ext = strtolower((string) $file->getOriginalExtension());
        if (!in_array($ext, self::ALLOWED, true)) {
            return $this->fail('仅支持 jpg / png / gif / webp 图片');
        }

        $size = (int) $file->getSize();
        if ($size <= 0 || $size > self::MAX_SIZE) {
            return $this->fail('图片大小不能超过 5MB');
        }

        $info = @getimagesize($file->getPathname());
        if ($info === false) {
            return $this->fail('文件不是有效的图片');
        }

        $subDir   = 'uploads/' . date('Ym');
        $saveDir  = public_path() . $subDir;
        if (!is_dir($saveDir) && !@mkdir($saveDir, 0755, true) && !is_dir($saveDir)) {
            return $this->fail('上传目录创建失败，请检查 public/uploads 目录权限');
        }

        $filename = date('d') . '_' . bin2hex(random_bytes(8)) . '.' . $ext;

        try {
            $file->move($saveDir, $filename);
        } catch (\Throwable $e) {
            return $this->fail('保存图片失败：' . $e->getMessage());
        }

        return $this->ok([
            'url'  => '/' . $subDir . '/' . $filename,
            'name' => $filename,
            'size' => $size,
        ], '上传成功');
    }
}
