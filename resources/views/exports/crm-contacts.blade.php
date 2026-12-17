<table>
    <thead>
        <tr>
            @if(in_array('display_name', $columns))
                <th style="background-color: #cccccc; font-weight: bold;">Name</th>
            @endif
            @if(in_array('contact_type', $columns))
                <th style="background-color: #cccccc; font-weight: bold;">{{ __('Contact type') }}</th>
            @endif
            @if(in_array('additional_types', $columns))
                <th style="background-color: #cccccc; font-weight: bold;">{{ __('Further contact types') }}</th>
            @endif
            @if(in_array('organizations', $columns))
                <th style="background-color: #cccccc; font-weight: bold;">{{ __('Organizations') }}</th>
                <th style="background-color: #cccccc; font-weight: bold;">{{ __('Designation') }}</th>
            @endif
            @if(in_array('created_at', $columns))
                <th style="background-color: #cccccc; font-weight: bold;">{{ __('Created at') }}</th>
            @endif
            @foreach($properties as $property)
                @if(in_array('prop_' . $property->id, $columns))
                    <th style="background-color: #cccccc; font-weight: bold;">{{ $property->name }}</th>
                @endif
            @endforeach
        </tr>
    </thead>
    <tbody>
        @foreach($contacts as $contact)
            <tr>
                @if(in_array('display_name', $columns))
                    <td>{{ $contact->display_name }}</td>
                @endif
                @if(in_array('contact_type', $columns))
                    <td>{{ $contact->contactType?->name }}</td>
                @endif
                {{-- Mehrere Einträge mit Semikolon getrennt: dieselbe Form liest der Import wieder ein --}}
                @if(in_array('additional_types', $columns))
                    <td>{{ $contact->additionalTypes->pluck('name')->implode('; ') }}</td>
                @endif
                @if(in_array('organizations', $columns))
                    @php($organizationLinks = $contact->organizationLinks->filter(fn ($link) => $link->organization !== null))
                    <td>{{ $organizationLinks->map(fn ($link) => $link->organization->display_name)->implode('; ') }}</td>
                    <td>{{ $organizationLinks->map(fn ($link) => (string) $link->label)->implode('; ') }}</td>
                @endif
                @if(in_array('created_at', $columns))
                    <td>{{ $contact->created_at?->format('d.m.Y H:i') }}</td>
                @endif
                @foreach($properties as $property)
                    @if(in_array('prop_' . $property->id, $columns))
                        {{-- Mehrfachauswahl kommagetrennt statt als JSON-Liste --}}
                        @php($propertyValue = $contact->propertyValues->firstWhere('crm_property_id', $property->id))
                        @if($property->type === \Artwork\Modules\Crm\Enums\CrmPropertyTypeEnum::UPLOAD)
                            {{-- Datei: Anzeigename statt des internen Speicherpfads --}}
                            <td>{{ $propertyValue?->value ? ($propertyValue->file_name ?? basename((string) $propertyValue->value)) : '' }}</td>
                        @else
                            <td>{{ \Artwork\Modules\Crm\Support\CrmPropertyValueFormat::exportText($property, $propertyValue?->value) }}</td>
                        @endif
                    @endif
                @endforeach
            </tr>
        @endforeach
    </tbody>
</table>
