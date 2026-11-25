@extends('layouts.app')
@section('title', 'Registrar tratamiento')
@section('content')
<form method="POST" action="{{ route('treatments.store') }}" novalidate>
    @csrf
    {{-- Componente Vue 3: cascada Lote → Animal y cálculo automático antes de guardar --}}
    <div id="treatment" class="row g-3"
         data-lot="{{ old('lot_id') }}" data-animal="{{ old('animal_id') }}" data-medicine="{{ old('medicine_id') }}"
         data-date="{{ old('applied_at', now()->format('Y-m-d')) }}"
         data-animals-url="{{ route('lots.animals', ['lot' => '__LOT__']) }}" data-preview-url="{{ route('treatments.preview') }}">

        <div class="col-lg-7">
            <div class="card h-100"><div class="card-body p-4">
                <h2 class="h6 fw-semibold mb-1">Datos del tratamiento</h2>
                <p class="hint mb-4">El veterinario elige el animal y el medicamento; el sistema calcula el resto.</p>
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
                    <div class="col-7 mb-3">
                        <label class="form-label" for="medicine_id">3. Medicamento</label>
                        <select id="medicine_id" name="medicine_id" v-model="medicineId" class="form-select @error('medicine_id') is-invalid @enderror">
                            <option value="">Seleccione…</option>
                            @foreach ($medicines as $m)
                                <option value="{{ $m->id }}">{{ $m->name }} ({{ $m->type }})</option>
                            @endforeach
                        </select>
                        @error('medicine_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                    <div class="col-5 mb-3">
                        <label class="form-label" for="applied_at">Fecha de aplicación</label>
                        <input id="applied_at" name="applied_at" type="date" v-model="appliedAt" class="form-control @error('applied_at') is-invalid @enderror">
                        @error('applied_at')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
                <x-field name="diagnosis" label="Diagnóstico" type="textarea" />

                <div class="form-check mb-3" v-if="p.ics_high || {{ $errors->has('confirm_ics') ? 'true' : 'false' }}">
                    <input class="form-check-input @error('confirm_ics') is-invalid @enderror" type="checkbox" name="confirm_ics" value="1" id="confirm_ics" @checked(old('confirm_ics'))>
                    <label class="form-check-label" for="confirm_ics">Confirmo que el animal fue revisado por el veterinario.</label>
                    @error('confirm_ics')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>

                <div class="d-flex gap-2">
                    <button class="btn btn-success px-4">Guardar</button>
                    <a href="{{ route('treatments.index') }}" class="btn btn-outline-secondary">Cancelar</a>
                </div>
            </div></div>
        </div>

        <div class="col-lg-5">
            <div class="card h-100"><div class="card-body p-4">
                <h2 class="h6 fw-semibold mb-3">Cálculo automático del Core</h2>
                <p class="text-secondary" v-if="!p.ready">Elija el animal y el medicamento para ver la dosis.</p>
                <template v-else>
                    <table class="table table-sm">
                        <tr><td class="text-secondary">Peso del animal</td><td class="text-end fw-semibold" v-text="p.weight + ' kg'"></td></tr>
                        <tr><td class="text-secondary">Dosis por kg</td><td class="text-end fw-semibold" v-text="p.dose_per_kg + ' ml/kg'"></td></tr>
                        <tr><td class="text-secondary">Dosis calculada</td><td class="text-end fw-bold text-success fs-5" v-text="p.dose + ' ml'"></td></tr>
                        <tr><td class="text-secondary">Dosis máxima</td><td class="text-end fw-semibold" v-text="p.max_dose + ' ml'"></td></tr>
                        <tr><td class="text-secondary">Días de retiro</td><td class="text-end fw-semibold" v-text="p.withdrawal_days + ' días'"></td></tr>
                        <tr><td class="text-secondary">Fin del retiro</td><td class="text-end fw-semibold" v-text="p.withdrawal_until"></td></tr>
                        <tr><td class="text-secondary">Costo</td><td class="text-end fw-semibold" v-text="'$' + p.cost.toFixed(2)"></td></tr>
                        <tr><td class="text-secondary">ICS actual → nuevo</td><td class="text-end fw-semibold" v-text="p.ics_now + ' → ' + p.ics_new + ' (umbral ' + p.threshold + ')'"></td></tr>
                    </table>
                    <div class="alert py-2 mb-2" :class="p.capped ? 'alert-warning' : 'd-none'">La dosis se limitó a la dosis máxima del medicamento.</div>
                    <div class="alert py-2 mb-2" :class="p.interval_ok ? 'alert-success' : 'alert-danger'"
                         v-text="p.interval_ok ? '✓ Intervalo mínimo cumplido' + (p.days_since !== null ? ' (última dosis hace ' + p.days_since + ' días)' : '') + '.' : '✗ No han pasado ' + p.min_interval + ' días desde la última dosis (hace ' + p.days_since + ' días).'"></div>
                    <div class="alert alert-danger py-2 mb-2" v-if="!p.stock_ok" v-text="'✗ Stock insuficiente: hay ' + p.stock + ' ml.'"></div>
                    <div class="alert alert-danger py-2 mb-2" v-if="p.ics_high">⚠ El ICS supera el umbral: el animal ya recibió muchos medicamentos.</div>
                    <div class="alert alert-warning py-2 mb-0" v-if="p.withdrawal_days > 0" v-text="'⚠ El animal no podrá venderse hasta el ' + p.withdrawal_until + '.'"></div>
                </template>
            </div></div>
        </div>
    </div>
</form>
@endsection

@push('scripts')
<script src="{{ asset('js/vue.global.prod.js') }}"></script>
<script>
    const te = document.getElementById('treatment');
    Vue.createApp({
        data: () => ({
            lotId: te.dataset.lot || '', animalId: te.dataset.animal || '', medicineId: te.dataset.medicine || '',
            appliedAt: te.dataset.date || '', animals: [], loading: false, p: { ready: false },
        }),
        watch: {
            lotId() { this.animalId = ''; this.loadAnimals(); },
            animalId() { this.loadPreview(); },
            medicineId() { this.loadPreview(); },
            appliedAt() { this.loadPreview(); },
        },
        mounted() { this.loadAnimals().then(() => this.loadPreview()); },
        methods: {
            async loadAnimals() {
                this.animals = [];
                if (!this.lotId) return;
                this.loading = true;
                const r = await fetch(te.dataset.animalsUrl.replace('__LOT__', this.lotId), { headers: { Accept: 'application/json' } });
                this.animals = await r.json();
                this.loading = false;
            },
            async loadPreview() {
                if (!this.animalId || !this.medicineId) { this.p = { ready: false }; return; }
                const q = new URLSearchParams({ animal_id: this.animalId, medicine_id: this.medicineId, applied_at: this.appliedAt });
                const r = await fetch(te.dataset.previewUrl + '?' + q, { headers: { Accept: 'application/json' } });
                this.p = await r.json();
            },
        },
    }).mount(te);
</script>
@endpush
