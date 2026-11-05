@extends('layouts.app')
@section('title', $item->exists ? 'Editar pesaje' : 'Registrar pesaje')
@section('content')
    <x-form-card :action="$item->exists ? route('weighings.update', $item) : route('weighings.store')" :method="$item->exists ? 'PUT' : 'POST'" :back="route('weighings.index')" title="Datos del pesaje">

        {{--
            Componente Vue 3: dropdown en cascada Lote → Animal.
            Al elegir el LOTE, Vue pide al servidor (GET /admin/lots/{lote}/animals)
            los animales de ese lote y llena el segundo dropdown.
        --}}
        <div id="cascada"
             data-lot="{{ old('lot_id', $lotId) }}"
             data-animal="{{ old('animal_id', $item->animal_id) }}"
             data-url="{{ route('lots.animals', ['lot' => '__LOT__']) }}">
            <div class="row">
                <div class="col mb-3">
                    <label class="form-label" for="lot_id">1. Lote</label>
                    <select id="lot_id" name="lot_id" v-model="lotId" class="form-select @error('lot_id') is-invalid @enderror">
                        <option value="">Seleccione un lote…</option>
                        @foreach ($lots as $l)
                            <option value="{{ $l->id }}">{{ $l->code }} · {{ $l->name }}</option>
                        @endforeach
                    </select>
                    @error('lot_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col mb-3">
                    <label class="form-label" for="animal_id">2. Animal</label>
                    <select id="animal_id" name="animal_id" v-model="animalId" :disabled="!lotId || loading"
                            class="form-select @error('animal_id') is-invalid @enderror">
                        <option value="" v-text="placeholder"></option>
                        <option v-for="a in animals" :key="a.id" :value="String(a.id)" v-text="a.label"></option>
                    </select>
                    @error('animal_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    <div class="hint mt-1" v-if="lotId && !loading" v-text="animals.length + ' animal(es) en este lote'"></div>
                </div>
            </div>
        </div>

        <div class="row">
            <div class="col"><x-field name="weighed_at" label="Fecha del pesaje" type="date" :value="$item->weighed_at?->format('Y-m-d')" /></div>
            <div class="col"><x-field name="weight_kg" label="Peso (kg)" type="number" step="0.01" :value="$item->weight_kg" hint="El servidor verifica que el cambio de peso sea biológicamente posible." /></div>
        </div>
    </x-form-card>
@endsection

@push('scripts')
<script src="{{ asset('js/vue.global.prod.js') }}"></script>
<script>
    const el = document.getElementById('cascada');

    Vue.createApp({
        data() {
            return {
                lotId: el.dataset.lot || '',
                animalId: el.dataset.animal || '',
                animals: [],
                loading: false,
            };
        },
        computed: {
            placeholder() {
                if (!this.lotId) return 'Primero elija un lote';
                if (this.loading) return 'Cargando…';
                return this.animals.length ? 'Seleccione un animal…' : 'Este lote no tiene animales activos';
            },
        },
        watch: {
            // Cada vez que cambia el lote, se borra el animal y se recarga la lista.
            lotId() {
                this.animalId = '';
                this.loadAnimals();
            },
        },
        mounted() {
            // Al volver con un error de validación, se conserva lo que había elegido.
            this.loadAnimals();
        },
        methods: {
            async loadAnimals() {
                this.animals = [];
                if (!this.lotId) return;
                this.loading = true;
                const res = await fetch(el.dataset.url.replace('__LOT__', this.lotId), { headers: { Accept: 'application/json' } });
                this.animals = await res.json();
                this.loading = false;
            },
        },
    }).mount(el);
</script>
@endpush
