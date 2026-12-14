{!! $title !!}

@if($name)Hi {!! $name !!},

@endif
{!! $text !!}
@if(!empty($ctaUrl))

{!! $ctaLabel ?? 'Open Battle Asia' !!}: {!! $ctaUrl !!}
@endif

--
Battle Asia · https://battleasia.gg
