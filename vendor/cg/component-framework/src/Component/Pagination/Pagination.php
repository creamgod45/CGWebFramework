<?php

namespace Cg\ComponentFramework\Component\Pagination;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Support\SafeUrl;
use Cg\ComponentFramework\Support\Linker\LinkerAttributes;
use Cg\ComponentFramework\Support\RenderAttributes;
use Closure;
use Illuminate\Contracts\Pagination\CursorPaginator as CursorPaginatorContract;
use Illuminate\Contracts\Pagination\LengthAwarePaginator as LengthAwarePaginatorContract;
use Illuminate\Contracts\Pagination\Paginator as PaginatorContract;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;
use InvalidArgumentException;

class Pagination extends Component
{
    protected string $view = 'cg-component::Pagination.PaginationView';

    protected PaginatorContract|CursorPaginatorContract|Closure $paginator;

    protected int $onEachSide = 2;

    protected string $label = '分頁導覽';

    protected bool $showSummary = true;

    protected bool $hideWhenSinglePage = true;

    /** @var array{controller: string, method: string, params: array, target: string, extra: array}|null */
    protected ?array $pageRenderer = null;

    /** @var array{method: string, extra: array}|null */
    protected ?array $pageLinker = null;

    final protected function __construct(PaginatorContract|CursorPaginatorContract|Closure $paginator)
    {
        $this->paginator = $paginator;
    }

    public static function make(PaginatorContract|CursorPaginatorContract|Closure $paginator): static
    {
        return new static($paginator);
    }

    public function onEachSide(int $pages): static
    {
        if ($pages < 0 || $pages > 10) {
            throw new InvalidArgumentException('Pagination onEachSide 必須介於 0 到 10。');
        }

        $this->onEachSide = $pages;

        return $this;
    }

    public function label(string $label): static
    {
        if (trim($label) === '') {
            throw new InvalidArgumentException('Pagination accessible label 不可為空。');
        }

        $this->label = $label;

        return $this;
    }

    public function showSummary(bool $condition = true): static
    {
        $this->showSummary = $condition;

        return $this;
    }

    public function hideWhenSinglePage(bool $condition = true): static
    {
        $this->hideWhenSinglePage = $condition;

        return $this;
    }

    public function renderPagesWith(
        string $controller,
        string $target,
        string $method = 'components',
        array $params = [],
        array $extra = [],
    ): static {
        if ($this->pageLinker !== null) {
            throw new InvalidArgumentException('Pagination renderPagesWith 與 linkerPaginate 不可同時設定。');
        }

        if (trim($target) === '') {
            throw new InvalidArgumentException('Pagination render target 不可為空。');
        }

        // 提前驗證 controller、method、params 與額外屬性。
        RenderAttributes::render($controller, $method, $params, $target, $extra);
        $this->pageRenderer = compact('controller', 'method', 'params', 'target', 'extra');

        return $this;
    }

    public function linkerPaginate(string $method, array $extra = []): static
    {
        if ($this->pageRenderer !== null) {
            throw new InvalidArgumentException('Pagination linkerPaginate 與 renderPagesWith 不可同時設定。');
        }

        LinkerAttributes::bindingValue([['call' => $method, 'extra' => $extra]]);
        $this->pageLinker = compact('method', 'extra');

        return $this;
    }

    /** int＝頁碼；string＝cursor 分頁的游標，參數名稱改為 cursor。 */
    public function pageAttributes(int|string|null $page): HtmlString
    {
        if ($page === null) {
            return new HtmlString('');
        }

        $param = is_string($page) ? 'cursor' : 'page';

        if ($this->pageRenderer !== null) {
            return RenderAttributes::render(
                $this->pageRenderer['controller'],
                $this->pageRenderer['method'],
                array_merge($this->pageRenderer['params'], [$param => $page]),
                $this->pageRenderer['target'],
                $this->pageRenderer['extra'],
            );
        }

        if ($this->pageLinker !== null) {
            return LinkerAttributes::bind([[
                'call' => $this->pageLinker['method'],
                'on' => 'click',
                'extra' => array_merge($this->pageLinker['extra'], [$param => $page]),
                'prevent' => true,
            ]]);
        }

        return new HtmlString('');
    }

    public function safePageUrl(PaginatorContract $paginator, int $page): string
    {
        return $this->safeUrl($paginator->url($page)) ?? '#';
    }

    protected function viewData(): array
    {
        $paginator = $this->evaluate($this->paginator);

        if ($paginator instanceof CursorPaginatorContract) {
            return $this->cursorViewData($paginator);
        }

        if (! $paginator instanceof PaginatorContract) {
            throw new InvalidArgumentException('Pagination Closure 必須回傳 Laravel Paginator。');
        }

        $current = $paginator->currentPage();
        $last = $paginator instanceof LengthAwarePaginatorContract ? max(1, $paginator->lastPage()) : null;
        $pages = $last === null ? [] : $this->pageRange($current, $last);
        $hasPages = $paginator->previousPageUrl() !== null || $paginator->hasMorePages();

        if ($this->pageRenderer !== null) {
            $seed = $this->nodeKey ?? 'instance-'.spl_object_id($this);
            $this->renderObject('pagination-'.Str::lower(substr(hash('xxh128', $seed), 0, 12)), ['render']);
        }

        return [
            'paginator' => $paginator,
            'cursor' => false,
            'previousPage' => $current - 1,
            'nextPage' => $current + 1,
            'currentPage' => $current,
            'lastPage' => $last,
            'pages' => $pages,
            'hasPages' => $hasPages,
            'previousUrl' => $this->safeUrl($paginator->previousPageUrl()),
            'nextUrl' => $this->safeUrl($paginator->nextPageUrl()),
            'label' => $this->label,
            'showSummary' => $this->showSummary,
            'hideWhenSinglePage' => $this->hideWhenSinglePage,
            'total' => $paginator instanceof LengthAwarePaginatorContract ? $paginator->total() : null,
            'from' => $paginator->firstItem(),
            'to' => $paginator->lastItem(),
        ];
    }

    /** cursor 分頁沒有頁碼與總數，只有上一頁／下一頁。 */
    private function cursorViewData(CursorPaginatorContract $paginator): array
    {
        if ($this->pageRenderer !== null) {
            $seed = $this->nodeKey ?? 'instance-'.spl_object_id($this);
            $this->renderObject('pagination-'.Str::lower(substr(hash('xxh128', $seed), 0, 12)), ['render']);
        }

        return [
            'paginator' => $paginator,
            'cursor' => true,
            'previousPage' => $paginator->previousCursor()?->encode(),
            'nextPage' => $paginator->nextCursor()?->encode(),
            'currentPage' => null,
            'lastPage' => null,
            'pages' => [],
            'hasPages' => $paginator->hasPages(),
            'previousUrl' => $this->safeUrl($paginator->previousPageUrl()),
            'nextUrl' => $this->safeUrl($paginator->nextPageUrl()),
            'label' => $this->label,
            'showSummary' => false,
            'hideWhenSinglePage' => $this->hideWhenSinglePage,
            'total' => null,
            'from' => null,
            'to' => null,
        ];
    }

    /** @return list<array{page: int}|array{ellipsis: true}> */
    private function pageRange(int $current, int $last): array
    {
        $start = max(1, $current - $this->onEachSide);
        $end = min($last, $current + $this->onEachSide);
        $middle = $start <= $end ? range($start, $end) : [];
        $numbers = array_unique(array_merge(
            [1],
            $middle,
            [$last],
        ));
        sort($numbers);
        $items = [];
        $previous = null;

        foreach ($numbers as $page) {
            if ($previous !== null && $page - $previous > 1) {
                $items[] = $this->ellipsisEntry();
            }

            $items[] = $this->pageEntry($page);
            $previous = $page;
        }

        return $items;
    }

    /** @return array{page: int} */
    private function pageEntry(int $page): array
    {
        return ['page' => $page];
    }

    /** @return array{ellipsis: true} */
    private function ellipsisEntry(): array
    {
        return ['ellipsis' => true];
    }

    private function safeUrl(?string $url): ?string
    {
        if (! SafeUrl::http($url)) {
            throw new InvalidArgumentException('Pagination 產生了不安全的 URL。');
        }

        return $url;
    }
}
