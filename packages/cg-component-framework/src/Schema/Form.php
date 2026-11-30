<?php

namespace Cg\ComponentFramework\Schema;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Contracts\RequiresMultipart;
use Cg\ComponentFramework\Component\Support\NodeCollection;
use Cg\ComponentFramework\Component\Support\SafeUrl;
use InvalidArgumentException;

final class Form extends Schema
{
    protected string $schemaType = 'form';

    protected string $method = 'POST';

    protected ?string $action = null;

    protected bool $csrf = true;

    protected ?bool $multipart = null;

    protected bool $novalidate = false;

    public function method(string $method): static
    {
        $method = strtoupper($method);

        if (! in_array($method, ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            throw new InvalidArgumentException('Form method 只接受 GET、POST、PUT、PATCH 或 DELETE。');
        }

        $this->method = $method;

        return $this;
    }

    public function action(?string $action): static
    {
        if (! SafeUrl::form($action)) {
            throw new InvalidArgumentException('Form action 只接受安全的相對、http 或 https 網址。');
        }

        $this->action = $action;

        return $this;
    }

    public function csrf(bool $condition = true): static
    {
        $this->csrf = $condition;

        return $this;
    }

    public function multipart(bool $condition = true): static
    {
        $this->multipart = $condition;

        return $this;
    }

    public function novalidate(bool $condition = true): static
    {
        $this->novalidate = $condition;

        return $this;
    }

    protected function viewData(): array
    {
        $data = parent::viewData();
        $components = $this->getComponents()->all();
        $requiresMultipart = collect($components)->contains(
            static fn (Component $component): bool => $component instanceof RequiresMultipart
                && $component->requiresMultipart(),
        );

        // Form 必須先解析 lazy components 才能判斷 enctype；用已解析結果建立
        // render collection，確保 Closure 在單次 render 中只執行一次。
        $data['components'] = new NodeCollection($this, Component::class, $components);

        return $data + [
            'method' => $this->method === 'GET' ? 'GET' : 'POST',
            'spoofedMethod' => in_array($this->method, ['PUT', 'PATCH', 'DELETE'], true) ? $this->method : null,
            'action' => $this->action,
            'csrf' => $this->csrf && $this->method !== 'GET',
            'multipart' => $this->multipart ?? $requiresMultipart,
            'novalidate' => $this->novalidate,
        ];
    }
}
