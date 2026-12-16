<?php
declare(strict_types=1);

namespace app\model;

use think\Model;

/**
 * 文章分类模型
 *
 * @property int    $id
 * @property string $name
 * @property int    $sort
 * @property string $created_at
 * @property string $updated_at
 */
class Category extends Model
{
    protected $name = 'categories';

    protected $autoWriteTimestamp = false;
}
