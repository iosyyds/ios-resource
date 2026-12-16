<?php
declare(strict_types=1);

namespace app\controller\api\admin;

use app\BaseController;
use app\model\Article;
use app\model\Category as CategoryModel;
use think\facade\Db;
use think\response\Json;

/**
 * 后台：分类管理
 */
class Category extends BaseController
{
    public function index(): Json
    {
        $rows = CategoryModel::order('sort', 'asc')->order('id', 'asc')->select()->toArray();

        $counts = [];
        $allCounts = Db::name('articles')
            ->field('category_id, COUNT(*) AS total')
            ->group('category_id')
            ->select()
            ->toArray();
        foreach ($allCounts as $row) {
            $counts[(int) $row['category_id']] = (int) $row['total'];
        }

        $list = [];
        foreach ($rows as $row) {
            $list[] = [
                'id'            => (int) $row['id'],
                'name'          => (string) $row['name'],
                'sort'          => (int) $row['sort'],
                'article_count' => $counts[(int) $row['id']] ?? 0,
                'created_at'    => $row['created_at'],
            ];
        }

        return $this->ok(['list' => $list]);
    }

    /**
     * 新增或更新分类：POST /api/admin/categories 或 /api/admin/categories/:id
     */
    public function save($id = 0): Json
    {
        $id   = (int) $id;
        $data = $this->payload();
        $name = trim((string) ($data['name'] ?? ''));
        $sort = (int) ($data['sort'] ?? 0);

        if ($name === '') {
            return $this->fail('请填写分类名称');
        }
        if (mb_strlen($name) > 30) {
            return $this->fail('分类名称不能超过 30 个字');
        }

        $duplicate = CategoryModel::where('name', $name)->where('id', '<>', $id)->find();
        if ($duplicate) {
            return $this->fail('已存在同名分类');
        }

        $now = date('Y-m-d H:i:s');

        if ($id > 0) {
            $category = CategoryModel::find($id);
            if (!$category) {
                return $this->fail('分类不存在', 404, 404);
            }
            $category->name       = $name;
            $category->sort       = $sort;
            $category->updated_at = $now;
            $category->save();

            return $this->ok(['id' => $id], '分类已更新');
        }

        $category = new CategoryModel();
        $category->name       = $name;
        $category->sort       = $sort;
        $category->created_at = $now;
        $category->updated_at = $now;
        $category->save();

        return $this->ok(['id' => (int) $category->id], '分类已添加');
    }

    public function delete($id): Json
    {
        $id       = (int) $id;
        $category = CategoryModel::find($id);
        if (!$category) {
            return $this->fail('分类不存在', 404, 404);
        }

        $count = (int) Article::where('category_id', $id)->count();
        if ($count > 0) {
            return $this->fail("该分类下还有 {$count} 篇文章，请先移到其他分类后再删除");
        }

        $category->delete();

        return $this->ok(null, '分类已删除');
    }
}
