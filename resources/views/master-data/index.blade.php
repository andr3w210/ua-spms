<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold text-gray-800">{{ $definition['label'] }}</h2>
    </x-slot>

    <div class="mx-auto max-w-7xl px-4 py-8 sm:px-6 lg:px-8">
        @if (session('status'))
            <p class="mb-4 rounded bg-green-100 p-3 text-green-800" role="status">{{ session('status') }}</p>
        @endif
        @if ($errors->any())
            <div class="mb-4 rounded bg-red-100 p-3 text-red-800" role="alert">{{ $errors->first() }}</div>
        @endif
        <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
            <a href="{{ route('master-data.index', ['type' => 'campuses']) }}" class="text-sm text-indigo-700">Master data</a>
            @can('create', $definition['model'])
                <a href="{{ route('master-data.create', ['type' => $type]) }}" class="rounded bg-indigo-700 px-4 py-2 text-sm text-white">Add record</a>
            @endcan
        </div>
        <div class="overflow-x-auto rounded bg-white shadow">
            <table class="w-full text-left text-sm">
                <thead class="bg-gray-50">
                    <tr>
                        @foreach ($definition['fields'] as $field)
                            @continue(! empty($field['admin_only']) && ! auth()->user()->hasRole(\App\Support\Roles::ADMIN))
                            <th class="px-4 py-3">{{ $field['label'] }}</th>
                        @endforeach
                        @can('create', $definition['model']) <th class="px-4 py-3">Actions</th> @endcan
                    </tr>
                </thead>
                <tbody class="divide-y">
                    @forelse ($records as $record)
                        <tr>
                            @foreach ($definition['fields'] as $name => $field)
                                @continue(! empty($field['admin_only']) && ! auth()->user()->hasRole(\App\Support\Roles::ADMIN))
                                @php($current = $record->$name instanceof \BackedEnum ? $record->$name->value : $record->$name)
                                <td class="px-4 py-3">
                                    @if (isset($options[$name]) && $current !== null)
                                        {{ $options[$name][$current] ?? ('Archived or unavailable #'.$current) }}
                                    @else
                                        {{ $current }}
                                    @endif
                                </td>
                            @endforeach
                            @can('update', $record)
                                <td class="whitespace-nowrap px-4 py-3">
                                    <a class="text-indigo-700" href="{{ route('master-data.edit', ['type' => $type, 'record' => $record->id]) }}">Edit</a>
                                    <form class="ml-3 inline" method="POST" action="{{ route('master-data.destroy', ['type' => $type, 'record' => $record->id]) }}" onsubmit="return confirm('Archive this record?')">
                                        @csrf @method('DELETE')
                                        <button class="text-red-700" type="submit">Archive</button>
                                    </form>
                                </td>
                            @endcan
                        </tr>
                    @empty
                        <tr><td class="px-4 py-4" colspan="{{ count($definition['fields']) + 1 }}">No records found.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-4">{{ $records->links() }}</div>
    </div>
</x-app-layout>
