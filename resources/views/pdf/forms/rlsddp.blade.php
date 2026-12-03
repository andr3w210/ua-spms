@extends('pdf.layout', ['appendix' => '75', 'title' => 'REPORT OF LOST, STOLEN, DAMAGED OR DESTROYED PROPERTY', 'pageMargins' => '0.65in 0.65in 0.55in 0.65in'])

@section('content')
    @include('pdf.partials.status-watermark', ['watermark' => $watermark])
    @include('pdf.partials.header-fields', ['rows' => [
        [['label' => 'Entity Name', 'value' => $document->entity_name], ['label' => 'Fund Cluster', 'value' => $document->fund_cluster]],
        [['label' => 'Department/Office', 'value' => $document->office?->name], ['label' => 'RLSDDP No.', 'value' => $document->document_number], ['label' => 'RLSDDP Date', 'value' => $document->document_date?->format('Y-m-d')]],
        [['label' => 'Accountable Officer', 'value' => $accountableOfficer?->name], ['label' => 'Designation', 'value' => $accountableOfficer?->position], ['label' => 'PAR No.', 'value' => $parDocument?->document_number], ['label' => 'PAR Date', 'value' => $parDocument?->document_date?->format('Y-m-d')]],
    ]])
    <p>Police notified: [ ] Yes &nbsp;&nbsp; [ ] No &nbsp;&nbsp; Police station: ____________________ &nbsp;&nbsp; Date: ______________</p>
    <p><strong>Status of Property:</strong> [{{ $report->incident_type === 'lost' ? 'X' : ' ' }}] Lost &nbsp; [{{ $report->incident_type === 'stolen' ? 'X' : ' ' }}] Stolen &nbsp; [{{ $report->incident_type === 'damaged' ? 'X' : ' ' }}] Damaged &nbsp; [{{ $report->incident_type === 'destroyed' ? 'X' : ' ' }}] Destroyed</p>
    <table class="tight"><thead><tr><th>Property No.</th><th>Description</th><th>Acquisition Cost</th></tr></thead>
        <tbody>@foreach ($rows as $line)<tr style="height:25pt"><td>{{ $line['property_number'] }}</td><td>{{ $line['description'] }}</td><td>{{ $line['acquisition_cost'] }}</td></tr>@endforeach</tbody>
    </table>
    <p class="field-label" style="margin-top:10pt">Circumstances:</p>
    <p style="min-height:70pt">{{ $report->circumstances }}</p>
    <p>I hereby certify that the item/s and circumstances stated above are true and correct.</p>
    <table class="no-border" style="margin-top:12pt"><tr>
        <td style="width:50%">@include('pdf.partials.signature-block', ['name' => $accountableOfficer?->name, 'designation' => $accountableOfficer?->position])<div class="signature-caption">Signature over Printed Name of Accountable Officer / Date</div></td>
        <td style="width:50%"><strong>Noted by:</strong>@include('pdf.partials.signature-block', ['name' => $notedBy?->name, 'designation' => $notedBy?->position])<div class="signature-caption">Signature over Printed Name of Immediate Supervisor / Date</div></td>
    </tr></table>
    <p>Government Issued ID: ____________________ &nbsp; ID No.: ____________________ &nbsp; Date Issued: ____________________</p>
    <p style="margin-top:12pt">SUBSCRIBED AND SWORN to before me this ______ day of ____________________, affiant exhibiting the above government issued identification card.</p>
    <table class="no-border"><tr><td>Doc. No. ________<br>Page No. ________<br>Book No. ________<br>Series of ________</td><td style="text-align:center">@include('pdf.partials.signature-block', ['name' => '', 'designation' => ''])<div class="signature-caption">Notary Public</div></td></tr></table>
@endsection
