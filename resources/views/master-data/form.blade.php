<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold text-gray-800">{{ $record ? 'Edit' : 'Add' }} - {{ $definition['label'] }}</h2>
    </x-slot>

    <div class="mx-auto max-w-2xl px-4 py-8">
        <form class="space-y-5 rounded bg-white p-6 shadow" method="POST" action="{{ $record ? route('master-data.update', ['type' => $type, 'record' => $record->id]) : route('master-data.store', ['type' => $type]) }}">
            @csrf
            @if ($record) @method('PUT') @endif
            @foreach ($definition['fields'] as $name => $field)
                @continue(! empty($field['admin_only']) && ! auth()->user()->hasRole(\App\Support\Roles::ADMIN))
                @php($current = $record?->$name instanceof \BackedEnum ? $record->$name->value : $record?->$name)
                <div>
                    <x-input-label :for="$name" :value="$field['label']" />
                    @if (isset($options[$name]))
                        <select id="{{ $name }}" name="{{ $name }}" class="mt-1 block w-full rounded border-gray-300" @if (empty($field['optional'])) required @endif>
                            <option value="">Select {{ $field['label'] }}</option>
                            @if (old($name, $current) !== null && ! $options[$name]->has(old($name, $current)))
                                <option value="{{ old($name, $current) }}" selected disabled>Archived or unavailable; select an active value</option>
                            @endif
                            @foreach ($options[$name] as $value => $label)
                                <option value="{{ $value }}" @selected((string) old($name, $current) === (string) $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    @else
                        <x-text-input :id="$name" :name="$name" class="mt-1 block w-full" :value="old($name, $current)" :required="empty($field['optional'])" maxlength="255" />
                    @endif
                    <x-input-error :messages="$errors->get($name)" class="mt-2" />
                </div>
            @endforeach
            <div class="flex items-center gap-4">
                <x-primary-button>Save</x-primary-button>
                <a href="{{ route('master-data.index', ['type' => $type]) }}" class="text-sm text-gray-600">Cancel</a>
            </div>
        </form>
    </div>
</x-app-layout>
