<?php
namespace app\controller;

use app\model\CmsArticle;
use app\model\CmsNav;
use app\model\CmsProduct;

class News extends BaseController
{
    public function index(?int $id = null)
    {
        $navModel = new CmsNav();
        $articleModel = new CmsArticle();

        $rootNav = $navModel->findWhere(['url_model' => 'news', 'pid' => 0])
            ?: $navModel->findWhere(['url_model' => 'news']);
        // /news/7.html is the historical root-news URL and must show every category.
        $isAggregate = $id === null || ($rootNav && $id === (int) $rootNav['id']);
        $currentNav = $isAggregate ? $rootNav : $navModel->find($id);
        if (!$currentNav) {
            $currentNav = $rootNav;
            $isAggregate = true;
        }

        $page = (int)($this->get('page', 1));
        $articleFields = 'id, title, subtitle, sketch, image, link, target, nav_id, create_time, browse, seo_title, seo_keyword, seo_content';
        $data = $isAggregate
            ? $articleModel->paginate(['status' => 1], $page, 8, $articleFields)
            : $articleModel->getListByNav((int)$currentNav['id'], $page, 8);

        $siblings = [];
        if ($rootNav) {
            $pid = $rootNav['id'];
            $siblings = $navModel->select(['pid' => $pid, 'status' => 1], '*', 'sort ASC');
        }

        $this->render('news/index', array_merge($this->getNewsSidebar(), [
            'currentNav' => $currentNav ?? [],
            'classify'   => $siblings,
            'list'       => $data['list'],
            'total'      => $data['total'],
            'page'       => $data['page'],
            'totalPage'  => $data['total_page'],
            'banner'     => ($currentNav['image'] ?? '') ?: (($rootNav['image'] ?? '') ?: '/upload/20240510/bacfd59f43877ced86eca6d241385b84.jpg'),
            'p_active'   => 6,
            'canonical_url' => $isAggregate
                ? $this->siteUrl('/news.html')
                : $this->siteUrl('/news/' . ($currentNav['id'] ?? 7) . '.html'),
            'page_title' => $currentNav['seo_title'] ?: $this->seoTitle($currentNav['title'] ?? '新闻资讯'),
            'page_keywords'   => $currentNav['seo_keyword'] ?? '',
            'page_description'=> $currentNav['seo_content'] ?? '',
        ]));
    }

    public function detail(int $id)
    {
        $articleModel = new CmsArticle();
        $detail = $articleModel->find($id);

        if (!$detail) {
            $destination = $articleModel->mergedTarget($id);
            if ($destination) {
                $query = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY);
                $this->redirect($destination . ($query ? '?' . $query : ''), 301);
            }
            http_response_code(404);
            $this->render('error/404', ['page_title' => '404']);
            return;
        }
        $articleModel->incrementBrowse($id);
        $this->renderArticle($detail);
    }

    public function renderArticle(array $detail)
    {
        $articleModel = new CmsArticle();
        $id = (int)$detail['id'];
        $prevNext = $articleModel->getPrevNext($id, $detail['nav_id'] ?? 0);

        $navModel = new CmsNav();
        $breadcrumb = $navModel->getBreadcrumb($detail['nav_id'] ?? 0);

        $currentNav = $navModel->find($detail['nav_id'] ?? 0) ?: [];
        $parentNav = !empty($currentNav['pid']) ? ($navModel->find((int) $currentNav['pid']) ?: []) : $currentNav;
        $classify = $navModel->select(['pid' => ($currentNav['pid'] ?? 0) ?: ($currentNav['id'] ?? 0), 'status' => 1], '*', 'sort ASC');
        $description = '';
        foreach (['seo_content', 'sketch', 'content'] as $field) {
            $plain = strip_tags(html_entity_decode((string) ($detail[$field] ?? ''), ENT_QUOTES, 'UTF-8'));
            $description = trim(preg_replace('/\s+/u', ' ', $plain) ?? '');
            if ($description !== '') break;
        }
        $image = ($detail['share_image'] ?? '') ?: ($detail['image'] ?? '');
        $title = trim($detail['seo_title'] ?? '') ?: $this->seoTitle($detail['title']);
        if (empty($detail['seo_content']) && mb_strlen($description) > 160) $description = mb_substr($description, 0, 159) . '…';

        $this->render('news/detail', array_merge($this->getNewsSidebar(), [
            'detail'     => $detail,
            'prev'       => $prevNext['prev'],
            'next'       => $prevNext['next'],
            'classify'   => $classify,
            'about_news' => $articleModel->getRelated($detail['nav_id'] ?? 0, $id, 8),
            'banner'     => ($currentNav['image'] ?? '') ?: (($parentNav['image'] ?? '') ?: '/upload/20240510/bacfd59f43877ced86eca6d241385b84.jpg'),
            'p_active'   => 6,
            'canonical_url' => $this->siteUrl('/detail/news' . $id . '.html'),
            'page_title'      => $title,
            'page_keywords'   => $detail['seo_keyword'] ?? '',
            'page_description'=> $description,
            'page_type'       => 'article',
            'page_image'      => $image,
            'structured_data' => array_merge([
                [
                    '@context' => 'https://schema.org',
                    '@type' => 'Article',
                    'mainEntityOfPage' => $this->currentUrl(),
                    'headline' => trim($detail['seo_title'] ?? '') ?: $detail['title'],
                    'datePublished' => date(DATE_ATOM, (int)$detail['create_time']),
                    'dateModified' => date(DATE_ATOM, max((int) $detail['create_time'], (int) $detail['update_time'])),
                    'author' => ['@type' => 'Organization', 'name' => $this->siteConfig['company_name'] ?? '广州志远搬家服务有限公司'],
                    'publisher' => ['@id' => $this->siteUrl('/#organization')],
                    'image' => $this->absoluteUrl($image),
                    'description' => $description,
                    'inLanguage' => 'zh-CN',
                ],
            ], $this->breadcrumbSchema([
                ['name' => '首页', 'url' => '/'],
                ['name' => '新闻资讯', 'url' => '/news.html'],
                ['name' => $detail['title'], 'url' => $this->currentUrl()],
            ])),
        ]));
    }

    /**
     * 常见问题
     */
    public function problem(int $id = 0)
    {
        return $this->index($id ?: 7);
    }
}
