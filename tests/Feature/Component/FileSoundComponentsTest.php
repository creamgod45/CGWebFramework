<?php

use App\Component\Card\Card;
use App\Component\File\File;
use App\Component\Sound\Sound;
use App\Component\Sound\SoundSource;
use App\Component\Sound\SoundTrack;
use Illuminate\Support\HtmlString;

it('renders downloadable files with safe metadata and trusted names', function () {
    $html = File::make(new HtmlString('<strong>季度報告.pdf</strong>'), '/files/report.pdf')
        ->description('<內部文件>')
        ->sizeBytes(1_572_864)
        ->mimeType('application/PDF')
        ->modifiedAt(new DateTimeImmutable('2026-09-09 14:30:00'))
        ->download('quarterly report.pdf')
        ->newTab()
        ->variant('compact')
        ->toHtml();

    expect($html)
        ->toContain('data-component="file"')
        ->toContain('cg-file--compact')
        ->toContain('href="/files/report.pdf"')
        ->toContain('target="_blank"')
        ->toContain('rel="noopener noreferrer"')
        ->toContain('download="quarterly report.pdf"')
        ->toContain('<strong>季度報告.pdf</strong>')
        ->toContain('&lt;內部文件&gt;')
        ->toContain('>PDF</span>')
        ->toContain('>1.5 MB</span>')
        ->toContain('>application/pdf</span>')
        ->toContain('>2026-09-09 14:30</span>')
        ->toContain('data-icon="file"')
        ->toContain('data-icon="download"');
});

it('suppresses file navigation and interactions when disabled', function () {
    $html = File::make('唯讀檔案.txt', '/files/read-only.txt')
        ->renderObject('file-row')
        ->disabled()
        ->toHtml();

    expect($html)
        ->toContain('aria-disabled="true"')
        ->toContain('is-disabled')
        ->not->toContain('href=')
        ->not->toContain('data-render-blade-object')
        ->not->toContain('data-icon="download"');
});

it('evaluates file metadata lazily once and formats byte boundaries', function () {
    $calls = 0;
    $html = File::make('archive.zip', '/files/archive.zip')
        ->sizeBytes(function () use (&$calls): int {
            $calls++;

            return 1024;
        })
        ->toHtml();

    expect($html)
        ->toContain('>1 KB</span>')
        ->toContain('>ZIP</span>')
        ->and($calls)->toBe(1);
});

it('validates file URLs metadata filenames and variants', function () {
    expect(fn () => File::make('檔案', 'javascript:alert(1)')->toHtml())
        ->toThrow(InvalidArgumentException::class, 'File URL')
        ->and(fn () => File::make('檔案', '/file')->sizeBytes(-1))
        ->toThrow(InvalidArgumentException::class, '不可小於 0')
        ->and(fn () => File::make('檔案', '/file')->sizeBytes(fn () => 1.5)->toHtml())
        ->toThrow(InvalidArgumentException::class, '非負整數')
        ->and(fn () => File::make('檔案', '/file')->mimeType('pdf')->toHtml())
        ->toThrow(InvalidArgumentException::class, '合法 MIME type')
        ->and(fn () => File::make('檔案', '/file')->modifiedAt(fn () => 'yesterday')->toHtml())
        ->toThrow(InvalidArgumentException::class, 'DateTimeInterface')
        ->and(fn () => File::make('檔案', '/file')->download('../secret'))
        ->toThrow(InvalidArgumentException::class, 'filename 不合法')
        ->and(fn () => File::make('檔案', '/file')->download("bad\nname"))
        ->toThrow(InvalidArgumentException::class, 'filename 不合法')
        ->and(fn () => File::make('檔案', '/file')->variant('card'))
        ->toThrow(InvalidArgumentException::class, 'default 或 compact');
});

it('renders native sound with multiple sources tracks and transcript', function () {
    $html = Sound::make(null, '產品訪談')
        ->sources([
            SoundSource::make('/audio/interview.opus', 'audio/ogg'),
            SoundSource::make('/audio/interview.mp3', 'audio/mpeg'),
        ])
        ->tracks([
            SoundTrack::make('/audio/zh.vtt', 'captions', '繁體中文', 'zh-TW')->default(),
            SoundTrack::make('/audio/chapters.vtt', 'chapters', '章節'),
        ])
        ->transcript([
            '<逐字稿>',
            new HtmlString('<p><strong>主持人：</strong>歡迎。</p>'),
        ], '閱讀逐字稿', true)
        ->showLabel()
        ->preload('auto')
        ->crossOrigin('anonymous')
        ->muted()
        ->loop()
        ->toHtml();

    expect($html)
        ->toContain('data-component="sound"')
        ->toContain('<figcaption')
        ->toContain('產品訪談')
        ->toContain('data-icon="audio"')
        ->toContain('<audio')
        ->toContain('controls')
        ->toContain('aria-label="產品訪談"')
        ->toContain('preload="auto"')
        ->toContain('crossorigin="anonymous"')
        ->toContain('muted')
        ->toContain('loop')
        ->not->toContain('autoplay')
        ->and(substr_count($html, '<source'))->toBe(2)
        ->and(substr_count($html, '<track'))->toBe(2)
        ->and($html)
        ->toContain('type="audio/ogg"')
        ->toContain('kind="captions"')
        ->toContain('srclang="zh-TW"')
        ->toContain('<details class="cg-sound__transcript"')
        ->toContain(' open ')
        ->toContain('閱讀逐字稿')
        ->toContain('&lt;逐字稿&gt;')
        ->toContain('<p><strong>主持人：</strong>歡迎。</p>');
});

it('resolves lazy sound transcripts once', function () {
    $calls = 0;
    $html = Sound::make('/audio/episode.mp3', '單集')
        ->transcript(function () use (&$calls): string {
            $calls++;

            return '逐字內容';
        })
        ->toHtml();

    expect($html)
        ->toContain('逐字內容')
        ->and($calls)->toBe(1);
});

it('enforces sound source and track boundaries', function () {
    expect(fn () => Sound::make(null, '音訊')->toHtml())
        ->toThrow(InvalidArgumentException::class, '至少需要一個 SoundSource')
        ->and(fn () => Sound::make('javascript:alert(1)', '音訊')->toHtml())
        ->toThrow(InvalidArgumentException::class, 'SoundSource source')
        ->and(fn () => SoundSource::make('/audio.mp3', 'video/mp4'))
        ->toThrow(InvalidArgumentException::class, 'audio MIME type')
        ->and(fn () => Sound::make(null, '音訊')->sources([Card::make('錯誤')]))
        ->toThrow(InvalidArgumentException::class, '只能包含 App\\Component\\Sound\\SoundSource')
        ->and(fn () => SoundTrack::make('/caption.vtt', 'captions', '字幕'))
        ->toThrow(InvalidArgumentException::class, '需要 language')
        ->and(fn () => Sound::make('/audio.mp3', '音訊')->tracks([
            SoundTrack::make('/one.vtt', 'captions', '一', 'zh')->default(),
            SoundTrack::make('/two.vtt', 'subtitles', '二', 'en')->default(),
        ])->toHtml())
        ->toThrow(InvalidArgumentException::class, '只能有一個 default')
        ->and(fn () => Sound::make('/audio.mp3', ' ')->toHtml())
        ->toThrow(InvalidArgumentException::class, 'label 必須是非空')
        ->and(fn () => Sound::make('/audio.mp3', '音訊')->preload('eager'))
        ->toThrow(InvalidArgumentException::class, 'preload 只接受')
        ->and(fn () => Sound::make('/audio.mp3', '音訊')->transcript('內容', ' '))
        ->toThrow(InvalidArgumentException::class, 'transcript label 不可為空');
});
