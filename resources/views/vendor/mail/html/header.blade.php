@props(['url'])
@use('App\Support\Branding')
@php($logo = Branding::current()['logo'])
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
{{-- Many mail programs hide pictures at first; they show the name instead. --}}
@if ($logo !== null)
<img src="{{ url($logo) }}" alt="{{ Branding::name() }}" style="max-height: 60px; max-width: 240px;">
@else
{!! $slot !!}
@endif
</a>
</td>
</tr>
