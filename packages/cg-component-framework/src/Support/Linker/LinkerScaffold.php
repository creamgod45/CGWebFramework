<?php

namespace Cg\ComponentFramework\Support\Linker;

use Cg\ComponentFramework\Http\LinkerComponents\LinkerComponent;
use Illuminate\Support\Str;

/**
 * make:linker / make:linker-action / linker:list 共用的位置與命名空間。
 *
 * 同一份程式碼跑在兩個地方：這個專案本身，以及打包後的 cg/component-framework
 * （放在使用者專案的 vendor/ 底下）。兩邊不一樣的只有三件事 ——
 *
 *   框架類別的命名空間   這裡是應用程式命名空間，套件裡是 Cg\ComponentFramework\
 *   使用者元件的命名空間 一律是應用程式自己的（…\Http\LinkerComponents）
 *   樣板與核心動作的位置 這裡在專案根目錄，套件裡在 vendor 套件根目錄
 *
 * 全部從執行期推出來，不寫死字串：打包時原始碼裡的應用程式命名空間會被
 * 整批換成套件命名空間，寫死的使用者命名空間也會被一起換掉。
 */
final class LinkerScaffold
{
    /** 框架的根目錄：這個專案的根目錄，或 vendor 裡的套件根目錄 */
    public static function frameworkPath(string $path = ''): string
    {
        return dirname(__DIR__, 3).($path === '' ? '' : DIRECTORY_SEPARATOR.$path);
    }

    /**
     * 樣板位置。專案根目錄的 stubs/ 優先（可以自己改一份），沒有就用框架內建的。
     */
    public static function stub(string $name): string
    {
        $override = base_path('stubs/'.$name);

        return is_file($override) ? $override : self::frameworkPath('stubs/'.$name);
    }

    /** 框架類別的命名空間前綴，含結尾反斜線 */
    public static function frameworkNamespace(): string
    {
        return Str::beforeLast(LinkerComponent::class, 'Http\\LinkerComponents\\LinkerComponent');
    }

    /** 使用者 Linker 元件的命名空間，不含結尾反斜線 */
    public static function componentNamespace(): string
    {
        return app()->getNamespace().'Http\\LinkerComponents';
    }

    /** 應用程式自己的動作表（make:linker-action 寫進這一份） */
    public static function applicationActions(): string
    {
        return resource_path('js/linker/actions.js');
    }

    /**
     * 所有 register('…') 所在的 JS 檔：框架內建的動作與應用程式自己的。
     * 在這個專案裡兩者是同一個檔案，只算一次。
     *
     * @return list<string>
     */
    public static function actionFiles(): array
    {
        $files = [];

        foreach ([self::frameworkPath('resources/js/linker/actions.js'), self::applicationActions()] as $path) {
            if (is_file($path)) {
                $files[(string) realpath($path)] = $path;
            }
        }

        return array_values($files);
    }
}
