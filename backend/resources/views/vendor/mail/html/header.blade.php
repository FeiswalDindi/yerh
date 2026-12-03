@props(['url'])
@php
    $siteUrl = rtrim((string) ($url ?: config('app.url', 'https://feiso.me')), '/');
    $logoUrl = $siteUrl.'/media/yerh-favicon-round.png?v=20261203c';
@endphp
<tr>
<td class="header">
<a href="{{ $siteUrl }}" style="display: inline-block; text-decoration: none;">
<img src="{{ $logoUrl }}" width="60" height="60" alt="" class="logo" style="width: 60px; height: 60px; max-height: 60px; border-radius: 9999px; border: 2px solid #192c57; background-color: #ffffff; display: block; margin: 0 auto 8px auto; object-fit: cover;">
<span style="display: block; color: #192c57; font-size: 16px; font-weight: 700; letter-spacing: 0.02em;">Your Education Resource Hub</span>
</a>
</td>
</tr>
