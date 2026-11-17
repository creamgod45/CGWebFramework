<?php

it('fresh 片段會轉成 force 並略過舊指紋', function () {
    $root = dirname(__DIR__, 2);
    $actions = (string) file_get_contents($root.'/resources/js/linker/actions.js');
    $transport = (string) file_get_contents($root.'/resources/js/renderBlade.js');
    $noteEvents = (string) file_get_contents($root.'/resources/js/Events/note.js');

    expect($actions)->toContain('force: args.fresh === true')
        ->and($transport)->toContain('if (known && !config.force)')
        ->and($noteEvents)->toContain("state.scope('noteForm:new').clear()")
        ->and($noteEvents)->toContain('force: true');
});
