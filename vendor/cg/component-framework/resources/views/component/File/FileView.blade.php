<article {!! $component->attributesHtml(['class' => [
            'cg-file', 'cg-file--'.$variant, 'is-disabled' => $disabled,
         ]], ['data-component', 'aria-disabled']) !!}
         data-component="file" @if($disabled) aria-disabled="true" @endif>
    @if($disabled)
        <span class="cg-file__content">
    @else
        <a class="cg-file__content" href="{{ $url }}" target="{{ $target }}"
           @if($rel !== null) rel="{{ $rel }}" @endif
           @if($download === true) download @elseif(is_string($download)) download="{{ $download }}" @endif
           {!! $component->interactionAttributes() !!}>
    @endif
        <span class="cg-file__icon">{!! $icon->toHtml() !!}</span>
        <span class="cg-file__body">
            <span class="cg-file__name">{{ $name }}</span>
            @if($description !== null)<span class="cg-file__description">{{ $description }}</span>@endif
            @if($extension !== null || $size !== null || $mimeType !== null || $modifiedAt !== null)
                <span class="cg-file__metadata">
                    @foreach(array_filter([$extension, $size, $mimeType, $modifiedAt]) as $metadata)
                        <span>{{ $metadata }}</span>
                    @endforeach
                </span>
            @endif
        </span>
        @unless($disabled)<span class="cg-file__download" aria-hidden="true">{!! \Cg\ComponentFramework\Component\Icon\Icon::make('download')->size('sm')->toHtml() !!}</span>@endunless
    @if($disabled)</span>@else</a>@endif
</article>
