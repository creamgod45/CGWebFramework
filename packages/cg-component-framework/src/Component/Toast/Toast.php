<?php

namespace Cg\ComponentFramework\Component\Toast;

use Cg\ComponentFramework\Component\Alert\Alert;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Str;
use InvalidArgumentException;

class Toast extends Alert
{
    protected string $view = 'cg-component::Toast.ToastView';

    protected string $kind = 'toast';

    protected string $toastId;

    protected int $timeout = 6000;

    protected int $delay = 0;

    protected bool $dismissible = true;

    protected function __construct(string|Htmlable|\Closure $message)
    {
        parent::__construct($message);
        $this->toastId = 'toast-'.Str::random(10);
    }

    public function id(string $id): static
    {
        if (! preg_match('/^[A-Za-z][A-Za-z0-9_.:-]*$/', $id)) {
            throw new InvalidArgumentException("Toast id 不合法 [{$id}]。");
        }

        $this->toastId = $id;

        return $this;
    }

    public function timeout(int $milliseconds): static
    {
        if ($milliseconds < 0) {
            throw new InvalidArgumentException('Toast timeout 不可小於 0。');
        }

        $this->timeout = $milliseconds;

        return $this;
    }

    public function delay(int $milliseconds): static
    {
        if ($milliseconds < 0) {
            throw new InvalidArgumentException('Toast delay 不可小於 0。');
        }

        $this->delay = $milliseconds;

        return $this;
    }

    public function stay(bool $closeable = true): static
    {
        return $this->timeout(0)->dismissible($closeable);
    }

    protected function viewData(): array
    {
        return $this->feedbackViewData() + [
            'toastId' => $this->toastId,
            'timeout' => $this->timeout,
            'delay' => $this->delay,
        ];
    }
}
