<table class="no-border header-fields">
    @foreach ($rows as $row)
        <tr>
            @foreach ($row as $field)
                <td>
                    <span class="field-label">{{ $field['label'] }}:</span>
                    {{ $field['value'] ?? '' }}
                </td>
            @endforeach
        </tr>
    @endforeach
</table>
