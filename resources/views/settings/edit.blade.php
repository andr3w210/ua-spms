<x-app-layout>
    <x-slot name="header">
        <h2 class="text-xl font-semibold text-gray-800">Settings</h2>
    </x-slot>

    <div class="mx-auto max-w-2xl px-4 py-8">
        @if (session('status'))
            <p class="mb-4 rounded bg-green-100 p-3 text-green-800" role="status">{{ session('status') }}</p>
        @endif
        <form class="space-y-5 rounded bg-white p-6 shadow" method="POST" action="{{ route('settings.update') }}">
            @csrf @method('PUT')
            <p class="text-sm text-gray-600">Number formats must contain YEAR and SERIAL exactly once. Changing settings does not renumber existing property.</p>
            <p class="text-sm text-gray-600">Depreciation uses a designated user linked to an employee. Estimates are fixed when an asset is activated.</p>
            @foreach ($fields as $key => $label)
                <div>
                    <x-input-label :for="$key" :value="$label" />
                    @if ($key === 'property_label_size')
                        <select id="{{ $key }}" name="{{ $key }}" class="mt-1 block w-full rounded border-gray-300" required>
                            @foreach (['50x25' => '50 × 25 mm', '70x35' => '70 × 35 mm', '100x50' => '100 × 50 mm'] as $size => $label)
                                <option value="{{ $size }}" @selected(old($key, $settings[$key]) === $size)>{{ $label }}</option>
                            @endforeach
                        </select>
                    @else
                        <x-text-input :id="$key" :name="$key" class="mt-1 block w-full" :value="old($key, $settings[$key])" required />
                    @endif
                    <x-input-error :messages="$errors->get($key)" class="mt-2" />
                </div>
            @endforeach
            <div>
                <x-input-label for="depreciation_actor_user_id" value="Scheduled depreciation actor" />
                <select id="depreciation_actor_user_id" name="depreciation_actor_user_id" class="mt-1 block w-full rounded border-gray-300">
                    <option value="">Not configured</option>
                    @foreach ($depreciationActors as $actor)
                        <option value="{{ $actor->id }}" @selected((string) old('depreciation_actor_user_id', $depreciationActor) === (string) $actor->id)>{{ $actor->name }}</option>
                    @endforeach
                </select>
                <x-input-error :messages="$errors->get('depreciation_actor_user_id')" class="mt-2" />
            </div>
            <x-primary-button>Save settings</x-primary-button>
        </form>
    </div>
</x-app-layout>
