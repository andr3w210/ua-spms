<div class="signature-line"></div>
<div class="signature-caption">
    {{ $name ?? '' }}@if (! empty($designation))<br>{{ $designation }}@endif
    @if (! empty($office))<br>{{ $office }}@endif
    @if (! empty($signedAt))<br>{{ $signedAt instanceof \DateTimeInterface ? $signedAt->format('Y-m-d') : $signedAt }}@endif
</div>
