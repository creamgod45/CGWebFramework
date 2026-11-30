<?php

namespace Cg\ComponentFramework\Component\Card;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Support\NodeCollection;
use Cg\ComponentFramework\Component\Support\SafeUrl;
use Cg\ComponentFramework\Schema\Actions;
use Cg\ComponentFramework\Schema\Schema;
use Closure;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Str;
use InvalidArgumentException;

class Card extends Component
{
    public const COLORS = ['default', 'primary', 'success', 'warning', 'danger', 'info'];

    protected string $view = 'cg-component::Card.CardView';

    protected string|Htmlable|Closure|null $title = null;

    protected string|Htmlable|Closure|null $description = null;

    protected ?string $url = null;

    protected ?string $image = null;

    protected string $color = 'default';

    protected int $headingLevel = 3;

    protected bool $collapsible = false;

    protected bool $collapsed = false;

    protected bool $serverControlledCollapse = false;

    protected NodeCollection $body;

    protected Actions $actions;

    final protected function __construct(string|Htmlable|Closure|null $title = null)
    {
        $this->title = $title;
        $this->body = new NodeCollection($this);
        $this->actions = Actions::make();
    }

    public static function make(string|Htmlable|Closure|null $title = null): static
    {
        return new static($title);
    }

    public function title(string|Htmlable|Closure|null $title): static
    {
        $this->title = $title;

        return $this;
    }

    public function description(string|Htmlable|Closure|null $description): static
    {
        $this->description = $description;

        return $this;
    }

    public function url(?string $url): static
    {
        if (! self::isSafeUrl($url)) {
            throw new InvalidArgumentException('Card url 只接受相對網址或 http、https、mailto、tel。');
        }

        $this->url = $url;

        return $this;
    }

    public static function isSafeUrl(?string $url): bool
    {
        return SafeUrl::link($url);
    }

    public function image(?string $image): static
    {
        if (! SafeUrl::media($image)) {
            throw new InvalidArgumentException('Card image 只接受安全的相對、http 或 https 網址。');
        }

        $this->image = $image;

        return $this;
    }

    public function color(string $color): static
    {
        if (! in_array($color, self::COLORS, true)) {
            throw new InvalidArgumentException(
                'Card color 不支援 ['.$color.']；可用：'.implode(', ', self::COLORS).'。'
            );
        }

        $this->color = $color;

        return $this;
    }

    public function headingLevel(int $level): static
    {
        if ($level < 2 || $level > 6) {
            throw new InvalidArgumentException('Card headingLevel 必須介於 2 到 6。');
        }

        $this->headingLevel = $level;

        return $this;
    }

    public function body(mixed $content): static
    {
        $this->body = new NodeCollection($this, items: is_iterable($content) ? $content : [$content]);

        return $this;
    }

    public function schema(Schema $schema): static
    {
        $this->body->add($schema);

        return $this;
    }

    public function actions(Actions|iterable $actions): static
    {
        $this->actions = $actions instanceof Actions ? $actions : Actions::make($actions);

        return $this;
    }

    /** 純客戶端展開／收合，不發 request。 */
    public function collapsible(bool $condition = true, bool $collapsed = false): static
    {
        $this->collapsible = $condition;
        $this->collapsed = $collapsed;
        $this->serverControlledCollapse = false;

        if ($condition) {
            $this->ensureStateScope();
        }

        return $this;
    }

    /** 用 CardLinker 保存展開狀態；只有需要伺服器 guard 時才使用。 */
    public function serverCollapsible(bool $collapsed = false): static
    {
        $this->collapsible = true;
        $this->collapsed = $collapsed;
        $this->serverControlledCollapse = true;
        $this->ensureStateScope();
        $this->linker(CardLinker::$alias, ['collapsed' => $collapsed]);

        return $this;
    }

    public function getTitle(): string|Htmlable|null
    {
        return $this->evaluate($this->title);
    }

    public function getDescription(): string|Htmlable|null
    {
        return $this->evaluate($this->description);
    }

    public function getUrl(): ?string
    {
        return $this->url;
    }

    public function getImage(): ?string
    {
        return $this->image;
    }

    public function getBody(): NodeCollection
    {
        return $this->body;
    }

    public function getActions(): Actions
    {
        return $this->actions;
    }

    public function isCollapsible(): bool
    {
        return $this->collapsible;
    }

    public function isCollapsed(): bool
    {
        return $this->collapsed;
    }

    public function isCollapseServerControlled(): bool
    {
        return $this->serverControlledCollapse;
    }

    protected function viewData(): array
    {
        return [
            'title' => $this->getTitle(),
            'description' => $this->getDescription(),
            'url' => $this->getUrl(),
            'image' => $this->getImage(),
            'color' => $this->color,
            'headingLevel' => $this->headingLevel,
            'body' => $this->getBody(),
            'actions' => $this->getActions(),
            'collapsible' => $this->isCollapsible(),
            'collapsed' => $this->isCollapsed(),
            'serverControlledCollapse' => $this->isCollapseServerControlled(),
        ];
    }

    private function ensureStateScope(): void
    {
        if ($this->nodeKey === null) {
            $seed = $this->title instanceof Closure ? spl_object_id($this) : (string) $this->title;
            $this->nodeKey = 'card-'.Str::lower(substr(hash('xxh128', $seed), 0, 10));
        }

        $this->renderObject($this->nodeKey, ['state:read', 'state:write']);
        $this->attribute('data-state-init', 'collapsed='.($this->collapsed ? 'true' : 'false'));
    }
}
