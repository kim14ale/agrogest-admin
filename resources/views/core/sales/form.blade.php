@extends('layouts.app')
@section('title', 'Registrar venta')
@section('content')
<form method="POST" action="{{ route('sales.store') }}" novalidate>
    @csrf
    {{-- Componente Vue 3: cascada Lote → Animal, recomendación del Core y total en vivo --}}
    <div id="sale" class="row g-3"
         data-lot="{{ old('lot_id') }}" data-animal="{{ old('animal_id') }}" data-date="{{ old('sold_at', now()->format('Y-m-d')) }}"
         data-weight="{{ old('weight_kg') }}" data-price="{{ old('price_per_kg', $price) }}"
         data-animals-url="{{ route('lots.animals', ['lot' => '__LOT__']) }}" data-preview-url="{{ route('sales.preview') }}">

        <div class="col-lg-7">
            <div class="card h-100"><div class="card-body p-4">
                <h2 class="h6 fw-semibold mb-1">Datos de la venta</h2>
                <p class="hint mb-4">Todos los datos se validan en el servidor antes de guardar.</p>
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
                        <select id="animal_id" name="animal_id" v-model="animalId" :disabled="!lotId || loading" class="form-select @error('animal_id') is-invalid @enderror">
                            <option value="" v-text="lotId ? (loading ? 'Cargando…' : 'Seleccione un animal…') : 'Primero elija un lote'"></option>
                            <option v-for="a in animals" :key="a.id" :value="String(a.id)" v-text="a.label"></option>
                        </select>
                        @error('animal_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="row">
                    <div class="col mb-3">
                        <label class="form-label" for="sold_at">Fecha de venta</label>
                        <input id="sold_at" name="sold_at" type="date" v-model="soldAt" class="form-control @error('sold_at') is-invalid @enderror">
                        @error('sold_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col mb-3">
                        <label class="form-label" for="weight_kg">Peso de venta (kg)</label>
                        <input id="weight_kg" name="weight_kg" type="number" step="0.01" v-model="weight" class="form-control @error('weight_kg') is-invalid @enderror">
                        @error('weight_kg')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col mb-3">
                        <label class="form-label" for="price_per_kg">Precio por kg (USD)</label>
                        <input id="price_per_kg" name="price_per_kg" type="number" step="0.01" v-model="price" class="form-control @error('price_per_kg') is-invalid @enderror">
                        @error('price_per_kg')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <div class="row">
                    <div class="col-7"><x-field name="buyer_name" label="Nombre del comprador" /></div>
                    <div class="col-5"><x-field name="buyer_id_number" label="Cédula o RUC" hint="10 o 13 dígitos. Se valida el dígito verificador." /></div>
                </div>
                <div class="d-flex gap-2">
                    <button class="btn btn-success px-4">Registrar venta</button>
                    <a href="{{ route('sales.index') }}" class="btn btn-outline-secondary">Cancelar</a>
                </div>
            </div></div>
        </div>

        <div class="col-lg-5">
            <div class="card h-100"><div class="card-body p-4">
                <h2 class="h6 fw-semibold mb-3">Resumen del Core</h2>
                <p class="text-secondary" v-if="!p.ready">Elija un animal para ver su situación.</p>
                <template v-else>
                    <div class="alert alert-danger" v-if="p.blocked"><strong>⛔ Venta bloqueada.</strong> <span v-text="p.blocked_msg"></span></div>
                    <table class="table table-sm">
                        <tr><td class="text-secondary">Último peso</td><td class="text-end fw-semibold" v-text="p.weight + ' kg'"></td></tr>
                        <tr><td class="text-secondary">Peso objetivo</td><td class="text-end fw-semibold" v-text="p.target + ' kg'"></td></tr>
                        <tr><td class="text-secondary">IEE</td><td class="text-end fw-semibold" v-text="(p.iee ?? '—') + ' · ' + p.class"></td></tr>
                        <tr><td class="text-secondary">Costo acumulado</td><td class="text-end fw-semibold" v-text="'$' + p.cost_total.toFixed(2)"></td></tr>
                        <tr><td class="text-secondary">Total de la venta</td><td class="text-end fw-bold text-success fs-5" v-text="'$' + total.toFixed(2)"></td></tr>
                        <tr><td class="text-secondary">Margen estimado</td><td class="text-end fw-semibold" :class="total - p.cost_total >= 0 ? 'text-success' : 'text-danger'" v-text="'$' + (total - p.cost_total).toFixed(2)"></td></tr>
                    </table>
                    <div class="alert alert-info py-2 mb-0"><strong>Recomendación: <span v-text="p.recommendation"></span></strong><br><span v-text="p.detail"></span></div>
                </template>
            </div></div>
        </div>
    </div>
</form>
@endsection

@push('scripts')
<script src="{{ asset('js/vue.global.prod.js') }}"></script>
<script>
    const se = document.getElementById('sale');
    Vue.createApp({
        data: () => ({
            lotId: se.dataset.lot || '', animalId: se.dataset.animal || '', soldAt: se.dataset.date || '',
            weight: se.dataset.weight || '', price: se.dataset.price || '', animals: [], loading: false, p: { ready: false },
        }),
        computed: {
            total() { return (parseFloat(this.weight) || 0) * (parseFloat(this.price) || 0); },
        },
        watch: {
            lotId() { this.animalId = ''; this.loadAnimals(); },
            animalId() { this.loadPreview(true); },
            soldAt() { this.loadPreview(false); },
        },
        mounted() { this.loadAnimals().then(() => this.loadPreview(false)); },
        methods: {
            async loadAnimals() {
                this.animals = [];
                if (!this.lotId) return;
                this.loading = true;
                const r = await fetch(se.dataset.animalsUrl.replace('__LOT__', this.lotId), { headers: { Accept: 'application/json' } });
                this.animals = await r.json();
                this.loading = false;
            },
            async loadPreview(fillWeight) {
                if (!this.animalId) { this.p = { ready: false }; return; }
                const q = new URLSearchParams({ animal_id: this.animalId, sold_at: this.soldAt });
                const r = await fetch(se.dataset.previewUrl + '?' + q, { headers: { Accept: 'application/json' } });
                this.p = await r.json();
                if (fillWeight && this.p.ready) this.weight = this.p.weight; // propone el último peso
            },
        },
    }).mount(se);
</script>
@endpush
