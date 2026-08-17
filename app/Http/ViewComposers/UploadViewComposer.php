<?php

namespace App\Http\ViewComposers;

use App\Models\File;
use Illuminate\View\View;

class UploadViewComposer
{
    public function compose(View $view)
    {
        $files = File::limit(100)->get()->all();
        $view->with('files', $files);
    }
}
