# Content & Media

Content and media: cards, avatars, carousels, files, quotes, audio and video.

::: info
Every component also has the [common methods](./#common-methods) (key, visible, class, attributes, view…).
:::

## Avatar

<Badge type="info" text="avatar" /> 

Avatar. Falls back to initials without an image; supports a presence status.

```php
use Cg\ComponentFramework\Component\Avatar\Avatar;

Avatar::make('王小明')
    ->size('lg')
    ->status('online');
```

**Constructor**：`Avatar::make(Closure|string $name, Closure|string|null $source = null)`

**Options**

- `shape()`：`circle` · `rounded` · `square`
- `size()`：`xs` · `sm` · `md` · `lg` · `xl` · `2xl`
- `status()`：`online` · `offline` · `away` · `busy`

::: details All methods (7)
- `source(Closure|string|null $source)`
- `initials(Closure|string|null $initials)`
- `shape(string $shape)`
- `size(string $size)`
- `status(?string $status)`
- `eager(bool $condition = true)`
- `decorative(bool $condition = true)`
:::

## Card

<Badge type="info" text="card" /> 

Card, the most common content container: title, description, body, actions and image.

```php
use Cg\ComponentFramework\Component\Badge\Badge;
use Cg\ComponentFramework\Component\Button\Button;
use Cg\ComponentFramework\Component\Card\Card;

Card::make('方案升級')
    ->description('解鎖進階報表與團隊協作')
    ->color('primary')
    ->body(Badge::make('NT$ 299 / 月'))
    ->actions([
        Button::make('立即升級')->color('primary'),
    ]);
```

**Constructor**：`Card::make(Htmlable|Closure|string|null $title = null)`

**Options**

- `color()`：`default` · `primary` · `success` · `warning` · `danger` · `info`

::: details All methods (11)
- `title(Htmlable|Closure|string|null $title)`
- `description(Htmlable|Closure|string|null $description)`
- `url(?string $url)`
- `image(?string $image)`
- `color(string $color)`
- `headingLevel(int $level)`
- `body(mixed $content)`
- `schema(Schema $schema)`
- `actions(Actions|Traversable|array $actions)`
- `collapsible(bool $condition = true, bool $collapsed = false)`
- `serverCollapsible(bool $collapsed = false)`
:::

## Carousel

<Badge type="info" text="carousel" /> 

Carousel with autoplay, looping and fade effect.

```php
use Cg\ComponentFramework\Component\Carousel\Carousel;
use Cg\ComponentFramework\Component\Carousel\CarouselSlide;
use Cg\ComponentFramework\Component\Image\Image;

Carousel::make([
    CarouselSlide::make('spring', Image::make('/images/spring.jpg', '春季新品'))
        ->caption('春季新品'),
    CarouselSlide::make('summer', Image::make('/images/summer.jpg', '夏日特賣'))
        ->caption('夏日特賣'),
])->aspect('video')->autoplay(5)->loop();
```

**Constructor**：`Carousel::make(iterable $slides = [])`

**Options**

- `aspect()`：`auto` · `video` · `square` · `portrait`
- `effect()`：`slide` · `fade`

::: details All methods (12)
- `slides(iterable $slides)`
- `push(CarouselSlide $slide)`
- `label(string $label)`
- `active(?string $key)`
- `stateKey(string $key)`
- `aspect(string $aspect)`
- `effect(string $effect)`
- `controls(bool $condition = true)`
- `indicators(bool $condition = true)`
- `loop(bool $condition = true)`
- `autoplay(int $seconds = 5)`
- `withoutAutoplay()`
:::

## File

<Badge type="info" text="file" /> <Badge type="tip" text="download" />

File download card showing name, size, type and modified time.

```php
use Cg\ComponentFramework\Component\File\File;

File::make('2026 年報.pdf', '/files/annual-report.pdf')
    ->sizeBytes(2_400_000)
    ->mimeType('application/pdf')
    ->download();
```

**Constructor**：`File::make(Htmlable|Closure|string $name, Closure|string $url)`

**Options**

- `target()`：`_self` · `_blank`
- `variant()`：`default` · `compact`

::: details All methods (9)
- `description(Htmlable|Closure|string|null $description)`
- `sizeBytes(Closure|int|null $bytes)`
- `mimeType(Closure|string|null $mimeType)`
- `modifiedAt(DateTimeInterface|Closure|null $modifiedAt)`
- `icon(Icon|string|null $icon)`
- `download(string|bool $filename = true)`
- `newTab(bool $condition = true)`
- `variant(string $variant)`
- `disabled(Closure|bool $condition = true)`
:::

## Quote

<Badge type="info" text="quote" /> 

Quotation with author and source.

```php
use Cg\ComponentFramework\Component\Quote\Quote;

Quote::make('簡單是可靠的先決條件。')
    ->author('Edsger W. Dijkstra')
    ->align('center');
```

**Constructor**：`Quote::make(Htmlable|Closure|string $content)`

**Options**

- `align()`：`start` · `center` · `end`
- `size()`：`sm` · `md` · `lg`

::: details All methods (4)
- `author(Htmlable|Closure|string|null $author)`
- `source(Htmlable|Closure|string|null $title, Closure|string|null $url = null)`
- `align(string $alignment)`
- `size(string $size)`
:::

## Sound

<Badge type="info" text="sound" /> <Badge type="tip" text="audio" />

Audio player with multiple sources, text tracks and a transcript.

```php
use Cg\ComponentFramework\Component\Sound\Sound;

Sound::make('/audio/intro.mp3', '節目片頭')
    ->preload('metadata');
```

**Constructor**：`Sound::make(Closure|string|null $source, Closure|string $label = '音訊')`

**Options**

- `preload()`：`none` · `metadata` · `auto`
- `crossOrigin()`：`anonymous` · `use-credentials`

::: details All methods (11)
- `source(Closure|string $source, ?string $type = null)`
- `sources(iterable $sources)`
- `addSource(SoundSource $source)`
- `tracks(iterable $tracks)`
- `addTrack(SoundTrack $track)`
- `transcript(mixed $content, string $label = '顯示逐字稿', bool $open = false)`
- `showLabel(bool $condition = true)`
- `muted(bool $condition = true)`
- `loop(bool $condition = true)`
- `preload(string $preload)`
- `crossOrigin(?string $crossOrigin)`
:::

## Video

<Badge type="info" text="video" /> <Badge type="tip" text="media" />

Video player with poster, text tracks and playback options.

```php
use Cg\ComponentFramework\Component\Video\Video;

Video::make('/video/demo.mp4', '產品示範')
    ->poster('/images/demo-poster.jpg')
    ->dimensions(1280, 720)
    ->playsInline();
```

**Constructor**：`Video::make(Closure|string|null $source, Closure|string $label = '影片')`

**Options**

- `preload()`：`none` · `metadata` · `auto`
- `crossOrigin()`：`anonymous` · `use-credentials`

::: details All methods (14)
- `source(Closure|string $source, ?string $type = null)`
- `sources(iterable $sources)`
- `addSource(VideoSource $source)`
- `tracks(iterable $tracks)`
- `addTrack(VideoTrack $track)`
- `poster(Closure|string|null $poster)`
- `controls(bool $condition = true)`
- `autoplay(bool $condition = true)`
- `muted(bool $condition = true)`
- `loop(bool $condition = true)`
- `playsInline(bool $condition = true)`
- `preload(string $preload)`
- `crossOrigin(?string $crossOrigin)`
- `dimensions(?int $width, ?int $height)`
:::

---

<small>Generated from source by `scripts/wiki-components/generate.php`; every example is rendered as part of the build.</small>
