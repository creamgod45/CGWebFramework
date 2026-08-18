<?php

namespace App\Http\Controllers;

use App\Traits\HandlesFileDropUploads;

/**
 * FileDrop 的六個端點全部來自 trait，這個 controller 只是掛載點。
 *
 * 要接自己的儲存邏輯（S3、其他模型、其他框架）的話，
 * 在自己的 controller 用同一個 trait 並覆寫：
 *   fileDropDisk() / fileDropTargetDir() / fileDropPersist()
 * 就好，不必動前端。
 */
class FileDropController extends Controller
{
    use HandlesFileDropUploads;
}
