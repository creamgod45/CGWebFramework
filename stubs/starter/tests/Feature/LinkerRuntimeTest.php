<?php

namespace Tests\Feature;

use App\Models\User;
use Cg\ComponentFramework\Attributes\Linker\Computable;
use Cg\ComponentFramework\Attributes\Linker\Validate;
use Cg\ComponentFramework\Http\LinkerComponents\LinkerComponent;
use Cg\ComponentFramework\Support\Linker\LinkerRegistry;
use Cg\ComponentFramework\Support\Linker\LinkerResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * renderBlade 與 Linker 在這個專案裡接得起來：端點設定有輸出、指令有註冊、
 * 一次 Linker 呼叫從掛載到回應走得通。
 */
class LinkerRuntimeTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_expose_the_endpoint_configuration(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('data-cg-endpoints=', false)
            ->assertSee('<meta name="render-token"', false)
            ->assertSee(route('linker.call'), false);
    }

    public function test_linker_commands_are_available(): void
    {
        $this->artisan('linker:list')->assertSuccessful();
        $this->artisan('make:linker', ['name' => 'Order', '--dry-run' => true])->assertSuccessful();
        $this->artisan('make:linker-action', ['name' => 'ui.spinner', 'args' => ['target:string'], '--dry-run' => true])
            ->assertSuccessful();
    }

    public function test_a_linker_call_round_trips(): void
    {
        config(['linker.strict.referer' => false]);
        LinkerRegistry::register('starterProbe', StarterProbeLinker::class);

        $user = User::factory()->create();
        $this->actingAs($user);

        $html = Blade::render("<div @linker('starterProbe')></div>");
        preg_match('/data-linker-instance="([^"]+)"/', $html, $instance);

        $this->assertNotEmpty($instance, $html);

        $this->postJson(route('linker.call'), [
            'component' => 'starterProbe',
            'instance' => $instance[1],
            'method' => 'echo',
            'rev' => 0,
            'args' => ['text' => 'hello'],
        ])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.text', 'hello');
    }
}

final class StarterProbeLinker extends LinkerComponent
{
    public static string $alias = 'starterProbe';

    #[Computable]
    #[Validate(['text' => 'required|string|max:32'])]
    public function echo(array $args): LinkerResponse
    {
        return $this->ok(['text' => $args['text']]);
    }
}
