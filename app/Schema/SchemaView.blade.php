@if($schemaType === 'form')
    <form {!! $component->attributesHtml(
              ['class' => ['cg-schema', 'cg-schema--form']],
              ['method', 'action', 'enctype', 'novalidate'],
          ) !!}
          method="{{ $method }}" @if($action !== null) action="{{ $action }}" @endif
          @if($multipart) enctype="multipart/form-data" @endif
          @if($novalidate) novalidate @endif
          {!! $component->interactionAttributes() !!}>
        @if($csrf)
            @csrf
        @endif
        @if($spoofedMethod !== null)
            @method($spoofedMethod)
        @endif
        {!! $components->toHtml() !!}
    </form>
@else
    <div {!! $component->attributesHtml(['class' => ['cg-schema', 'cg-schema--'.$schemaType]]) !!}
         @if($schemaType === 'actions') role="group" @endif
         data-schema="{{ $schemaType }}"
         {!! $component->interactionAttributes() !!}>
        {!! $components->toHtml() !!}
    </div>
@endif
