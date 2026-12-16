<?php
declare(strict_types=1);

namespace app\controller\api;

use app\BaseController;
use app\model\Category as CategoryModel;
use think\facade\Db;
use think\response\Json;

/**
 * 公开接口：分类
 */
class Category extends BaseController
{
    public function index(): Json
    {
        $categories = CategoryModel::order('sort', 'asc')->order('id', 'asc')->select()->toArray();

        $counts = [];
        try {
            $rows = Db::name('articles')
                ->where('status', 1)
                ->field('category_id, COUNT(*) AS total')
                ->group('category_id')
                ->select()
                ->toArray();
            foreach ($rows as $row) {
                $counts[(int) $row['category_id']] = (int) $row['total'];
            }
        } catch (\Throwable $e) {
            // 忽略统计异常，保证分类列表可用
        }

        $list = [];
        foreach ($categories as $category) {
            $id = (int) $category['id'];
            $list[] = [
                'id'          => $id,
                'name'        => (string) $category['name'],
                'sort'        => (int) $category['sort'],
                'article_count' => $counts[$id] ?? 0,
            ];
        }

        return $this->ok(['list' => $list]);
    }
}
