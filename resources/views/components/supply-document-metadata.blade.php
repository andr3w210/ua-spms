@props(['document'])

<div class="space-y-1">
    <p>Entity: {{ $document->entity_name }}</p>
    <p>Fund cluster: {{ $document->fund_cluster }}</p>
    <p>Responsibility center code: {{ $document->responsibility_center_code }}</p>
</div>
