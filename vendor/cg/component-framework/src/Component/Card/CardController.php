<?php

namespace Cg\ComponentFramework\Component\Card;

use Cg\ComponentFramework\Http\Controllers\Controller;
use Cg\ComponentFramework\Traits\CanRenderCallSafely;
use Illuminate\Contracts\View\View;

/** renderBlade 的 Card adapter；只接受可安全轉成純量呈現的參數。 */
class CardController extends Controller
{
    use CanRenderCallSafely;

    public function renderCallSafely(array $params = [], string $method = 'components'): View
    {
        abort_unless($method === 'components', 422);

        $color = (string) ($params['color'] ?? 'default');

        if (! in_array($color, Card::COLORS, true)) {
            $color = 'default';
        }

        $url = filled($params['url'] ?? null) ? (string) $params['url'] : null;

        return Card::make((string) ($params['title'] ?? ''))
            ->description((string) ($params['description'] ?? ''))
            ->url(Card::isSafeUrl($url) ? $url : null)
            ->color($color)
            ->toView();
    }
}
