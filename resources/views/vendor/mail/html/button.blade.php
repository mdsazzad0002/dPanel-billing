@props([
    'url',
    'color' => 'primary',
    'align' => 'center',
])
@php
    $brand = \App\Support\Branding::current();
    // The sides of the button are its border.
    $style = $color === 'primary' && $brand['color'] !== null
        ? "background-color: {$brand['color']}; border-color: {$brand['color']}; color: {$brand['on_color']};"
        : null;
@endphp
<table class="action" align="{{ $align }}" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table width="100%" border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="{{ $align }}">
<table border="0" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td>
<a href="{{ $url }}" class="button button-{{ $color }}" @if ($style) style="{{ $style }}" @endif target="_blank" rel="noopener">{!! $slot !!}</a>
</td>
</tr>
</table>
</td>
</tr>
</table>
</td>
</tr>
</table>
