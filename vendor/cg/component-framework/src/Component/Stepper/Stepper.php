<?php

namespace Cg\ComponentFramework\Component\Stepper;

use Cg\ComponentFramework\Component\Component;
use Cg\ComponentFramework\Component\Icon\Icon;
use Cg\ComponentFramework\Component\Support\NodeCollection;
use InvalidArgumentException;

class Stepper extends Component
{
    public const ORIENTATIONS = ['horizontal', 'vertical'];

    protected string $view = 'cg-component::Stepper.StepperView';

    protected NodeCollection $steps;

    protected string $label = '流程進度';

    protected string $orientation = 'horizontal';

    protected ?string $activeStep = null;

    protected bool $numbered = true;

    final protected function __construct(iterable $steps = [])
    {
        $this->steps = new NodeCollection($this, Step::class, $steps);
    }

    public static function make(iterable $steps = []): static
    {
        return new static($steps);
    }

    public function steps(iterable $steps): static
    {
        $this->steps = new NodeCollection($this, Step::class, $steps);

        return $this;
    }

    public function push(Step $step): static
    {
        $this->steps->add($step);

        return $this;
    }

    public function label(string $label): static
    {
        if (trim($label) === '') {
            throw new InvalidArgumentException('Stepper accessible label 不可為空。');
        }

        $this->label = $label;

        return $this;
    }

    public function orientation(string $orientation): static
    {
        if (! in_array($orientation, self::ORIENTATIONS, true)) {
            throw new InvalidArgumentException('Stepper orientation 只接受 horizontal 或 vertical。');
        }

        $this->orientation = $orientation;

        return $this;
    }

    public function active(?string $key): static
    {
        if ($key !== null && ! preg_match('/^[A-Za-z][A-Za-z0-9_.-]*$/', $key)) {
            throw new InvalidArgumentException("Stepper active key 不合法 [{$key}]。");
        }

        $this->activeStep = $key;

        return $this;
    }

    public function numbered(bool $condition = true): static
    {
        $this->numbered = $condition;

        return $this;
    }

    protected function viewData(): array
    {
        $steps = [];

        foreach ($this->steps->all() as $index => $component) {
            $resolved = $component->resolve();
            $steps[] = $resolved + [
                'component' => $component,
                'key' => (string) $component->key(),
                'number' => $index + 1,
            ];
        }

        if ($steps === []) {
            throw new InvalidArgumentException('Stepper 至少需要一個 Step。');
        }

        if ($this->activeStep !== null) {
            $activeIndex = collect($steps)->search(fn (array $step): bool => $step['key'] === $this->activeStep);

            if ($activeIndex === false) {
                throw new InvalidArgumentException("Stepper active key [{$this->activeStep}] 不存在。");
            }

            if ($steps[$activeIndex]['disabled']) {
                throw new InvalidArgumentException("Stepper active key [{$this->activeStep}] 不可指向 disabled Step。");
            }

            foreach ($steps as $index => &$step) {
                $step['status'] = $step['disabled']
                    ? 'pending'
                    : ($index < $activeIndex ? 'complete' : ($index === $activeIndex ? 'current' : 'pending'));
            }
            unset($step);
        } else {
            $active = array_keys(array_filter(
                $steps,
                static fn (array $step): bool => in_array($step['status'], ['current', 'error'], true),
            ));

            if (count($active) > 1) {
                throw new InvalidArgumentException('Stepper 只能有一個 current 或 error Step。');
            }

            if ($active !== [] && $steps[$active[0]]['disabled']) {
                throw new InvalidArgumentException('Stepper disabled Step 不可為 current 或 error。');
            }

            if ($active === [] && collect($steps)->contains(fn (array $step): bool => $step['status'] !== 'complete')) {
                foreach ($steps as &$step) {
                    if (! $step['disabled'] && $step['status'] !== 'complete') {
                        $step['status'] = 'current';
                        break;
                    }
                }
                unset($step);
            }
        }

        foreach ($steps as &$step) {
            $step['marker'] = $step['icon']
                ?? match ($step['status']) {
                    'complete' => Icon::make('check')->size('sm'),
                    'error' => Icon::make('x')->size('sm'),
                    default => null,
                };
        }
        unset($step);

        return [
            'steps' => $steps,
            'label' => $this->label,
            'orientation' => $this->orientation,
            'numbered' => $this->numbered,
        ];
    }
}
