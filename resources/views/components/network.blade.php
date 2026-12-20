@props(['channel', 'status' => null])
@php($network = \Illuminate\Support\Str::before($channel, '_'))
@php($label = (\App\Models\Publication::CHANNELS[$channel] ?? $channel).($status ? ' · '.$status : ''))
<span {{ $attributes->class(['net', 'net--'.$network]) }} title="{{ $label }}"><x-social-icon :network="$network" /><span class="visually-hidden">{{ $label }}</span></span>
