<?php

namespace App\Http\Controllers;

use App\Http\Requests\FileFormRequest;
use App\Models\File;
use function view;

class UploadController extends Controller
{
    public function index()
    {
        return view('pages.file.index');
    }

    public function create(FileFormRequest $request)
    {

    }

    public function update(File $file, FileFormRequest $request)
    {

    }

    public function delete(File $file, FileFormRequest $request)
    {

    }
}
