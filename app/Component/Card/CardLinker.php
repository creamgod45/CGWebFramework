<?php

namespace App\Component\Card;

use App\Attributes\Linker\Computable;
use App\Http\LinkerComponents\LinkerComponent;
use App\Support\Linker\LinkerResponse;

/** Card 可選的伺服器端互動；普通 Card 不會建立這個 instance。 */
class CardLinker extends LinkerComponent
{
    public static string $alias = 'card';

    public function mount(array $params = []): void
    {
        $this->set('collapsed', (bool) ($params['collapsed'] ?? false));
    }

    #[Computable]
    public function toggle(): LinkerResponse
    {
        $collapsed = ! (bool) $this->get('collapsed', false);
        $this->set('collapsed', $collapsed);

        return $this->ok(['collapsed' => $collapsed]);
    }
}
