<?php

declare(strict_types=1);

namespace Web200\Seo\Plugin;

use Magento\Catalog\Block\Product\ListProduct;
use Magento\Catalog\Block\Product\ProductList\Toolbar;
use Magento\Catalog\Controller\Category\View;
use Magento\Catalog\Helper\Category as CategoryHelper;
use Magento\Framework\Escaper;
use Magento\Framework\UrlInterface;
use Magento\Framework\View\Page\Config as PageConfig;
use Magento\Framework\View\Result\Page;
use Magento\Theme\Block\Html\Pager;
use Web200\Seo\Provider\CanonicalConfig;

/**
 * Class AddCategoryCanonical
 *
 * @package   Web200\Seo\Plugin
 * @author    Web200 <contact@web200.fr>
 * @copyright 2021 Web200
 * @license   https://opensource.org/licenses/osl-3.0.php Open Software License (OSL 3.0)
 * @link      https://www.web200.fr/
 */
class AddCategoryCanonical
{
    /**
     * AddCanonicalToCategories constructor.
     *
     * @param CanonicalConfig $canonicalConfig
     * @param CategoryHelper  $categoryHelper
     * @param PageConfig      $pageConfig
     * @param UrlInterface    $urlBuilder
     * @param Escaper         $escaper
     */
    public function __construct(
        protected CanonicalConfig $canonicalConfig,
        protected CategoryHelper $categoryHelper,
        protected PageConfig $pageConfig,
        protected UrlInterface $urlBuilder,
        protected Escaper $escaper
    ) {
    }

    /**
     * Execute
     *
     * @param View $subject
     * @param Page $page
     *
     * @return mixed
     */
    public function afterExecute(View $subject, $page)
    {
        if (!($page instanceof Page)) {
            return $page;
        }

        if (!$this->canonicalConfig->isRelPagination()) {
            return $page;
        }

        if (!$page->getLayout()) {
            return $page;
        }

        /** @var ListProduct $productListBlock */
        $productListBlock = $page->getLayout()->getBlock('category.products.list');
        if (!$productListBlock) {
            return $page;
        }

        /** @var Toolbar $toolbarBlock */
        $toolbarBlock = $productListBlock->getToolbarBlock();
        /** @var Pager $pagerBlock */
        $pagerBlock = $toolbarBlock->getChildBlock('product_list_toolbar_pager');
        if (!$pagerBlock) {
            return $page;
        }

        $category = $productListBlock->getLayer()->getCurrentCategory();
        $collection = $productListBlock->getLayer()->getProductCollection();

        // This plugin runs on the controller, long before ListProduct::initToolbar
        // configures the collection. Reading the pager below counts the collection,
        // which executes the fulltext search and freezes its filters — at the
        // DEFAULT page size/page/sort, silently discarding the visitor's toolbar
        // selection (p / product_list_limit / order had no effect on the item set).
        // Configure the toolbar first, exactly like ListProduct::configureToolbar
        // will later, so the search executes with the real parameters and the later
        // init is an idempotent re-application.
        $orders = $productListBlock->getAvailableOrders();
        if ($orders) {
            $toolbarBlock->setAvailableOrders($orders);
        }
        $sort = $productListBlock->getSortBy();
        if ($sort) {
            $toolbarBlock->setDefaultOrder($sort);
        }
        $dir = $productListBlock->getDefaultDirection();
        if ($dir) {
            $toolbarBlock->setDefaultDirection($dir);
        }
        $modes = $productListBlock->getModes();
        if ($modes) {
            $toolbarBlock->setModes($modes);
        }
        $toolbarBlock->setCollection($collection);

        // setLimit BEFORE setCollection — Pager::setCollection re-applies the
        // pager's own limit, and an unconfigured pager falls back to the FIRST
        // available limit, stomping the page size the toolbar just applied
        // (Toolbar::getPagerHtml configures the pager the same way).
        $pagerBlock->setAvailableLimit($toolbarBlock->getAvailableLimit())
            ->setLimit($toolbarBlock->getLimit())
            ->setCollection($collection);

        if ($this->categoryHelper->canUseCanonicalTag()) {
            $this->pageConfig->getAssetCollection()->remove($category->getUrl());
        }

        $this->pageConfig->addRemotePageAsset(
            $this->getPageUrl($pagerBlock->getPageVarName(), $pagerBlock->getCurrentPage()),
            'canonical',
            ['attributes' => ['rel' => 'canonical']]
        );

        if ($pagerBlock->getCurrentPage() > 1) {
            $this->pageConfig->addRemotePageAsset(
                $this->getPageUrl($pagerBlock->getPageVarName(), $pagerBlock->getCollection()->getCurPage(-1)),
                'link_rel',
                ['attributes' => ['rel' => 'prev']]
            );
        }
        if ($pagerBlock->getCurrentPage() < $pagerBlock->getLastPageNum()) {
            $this->pageConfig->addRemotePageAsset(
                $this->getPageUrl($pagerBlock->getPageVarName(), $pagerBlock->getCollection()->getCurPage(+1)),
                'link_rel',
                ['attributes' => ['rel' => 'next']]
            );
        }

        return $page;
    }

    /**
     * Retrieve page URL by defined parameters
     *
     * @param string $varName
     * @param int    $page
     *
     * @return string
     */
    protected function getPageUrl(string $varName, int $page): string
    {
        $urlParams                 = [];
        $urlParams['_current']     = false;
        $urlParams['_escape']      = true;
        $urlParams['_use_rewrite'] = true;
        if ($page > 1) {
            $urlParams['_query'] = [$varName => $page];
        }

        return $this->escaper->escapeUrl($this->urlBuilder->getUrl('*/*/*', $urlParams));
    }
}
