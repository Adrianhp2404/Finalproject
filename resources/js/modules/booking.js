// Reserva de citas (Alpine). El servidor es la fuente de verdad: aquí solo se guía al cliente
// y se piden las horas libres; al enviar, el servidor vuelve a validar todo.

const fmtLong = (d) => new Date(`${d}T12:00:00`).toLocaleDateString('es-ES', { weekday: 'long', day: 'numeric', month: 'long' });

const addDays = (iso, n) => {
    const d = new Date(`${iso}T12:00:00Z`);
    d.setUTCDate(d.getUTCDate() + n);
    return d.toISOString().slice(0, 10);
};
const fmtAria = (d) => new Date(`${d}T12:00:00`).toLocaleDateString('es-ES', { weekday: 'long', day: 'numeric', month: 'long' });
const monthTitle = (m) => {
    const [y, mo] = m.split('-').map(Number);
    return new Date(Date.UTC(y, mo - 1, 1, 12)).toLocaleDateString('es-ES', { month: 'long', year: 'numeric', timeZone: 'UTC' });
};
const shiftMonth = (m, n) => {
    const [y, mo] = m.split('-').map(Number);
    const d = new Date(Date.UTC(y, mo - 1 + n, 1, 12));
    return `${d.getUTCFullYear()}-${String(d.getUTCMonth() + 1).padStart(2, '0')}`;
};

const STATUS_TEXT = { green: 'libre', yellow: 'pocas horas', red: 'completo', closed: 'no disponible' };
// Texto corto bajo el número (solo se ve en pantallas anchas).
const STATUS_HINT = { green: 'libre', yellow: 'pocas', red: 'completo', closed: '' };

const initials = (name) => {
    const parts = String(name || '').trim().split(/\s+/).filter(Boolean);
    if (!parts.length) return '?';
    return (parts[0][0] + (parts.length > 1 ? parts[parts.length - 1][0] : '')).toUpperCase();
};

export function bookingFlow(cfg) {
    const reschedule = cfg.mode === 'reschedule';

    return {
        cfg,
        step: reschedule ? 3 : 1,
        serviceId: null,
        staffId: '',
        staffPicked: false,
        submitting: false,
        month: (cfg.today || '').slice(0, 7),
        monthDays: null,
        date: null,
        time: null,
        times: [],
        loading: false,
        timesLoading: false,
        failed: false,
        weekdays: ['L', 'M', 'X', 'J', 'V', 'S', 'D'],
        fmtLong,
        initials,

        init() {
            // Al volver con «atrás» (bfcache) el botón no debe quedarse bloqueado.
            window.addEventListener('pageshow', (e) => {
                if (e.persisted) this.submitting = false;
            });
            if (reschedule) {
                this.loadMonth().then(() => this.restore());
                return;
            }
            const old = cfg.old;
            if (old && old.service_id && cfg.services.some((s) => s.id === Number(old.service_id))) {
                this.serviceId = Number(old.service_id);
                this.staffId = cfg.allowStaff ? old.staff_id || '' : '';
                this.staffPicked = true;
                if (old.date) this.month = old.date.slice(0, 7);
                this.loadMonth().then(() => this.restore());
            }
        },

        async restore() {
            const old = cfg.old;
            const cell = old && old.date && this.monthDays ? this.monthDays[old.date] : null;
            if (!cell || !['green', 'yellow'].includes(cell.status)) return;
            await this.pickDate(old.date);
            if (old.time && this.times.includes(old.time)) {
                this.time = old.time;
                this.step = 5;
            }
        },

        get service() {
            return cfg.services.find((s) => s.id === this.serviceId) || null;
        },
        get needsStaffStep() {
            return Boolean(cfg.allowStaff && this.service && this.service.staff.length > 1);
        },
        get staffName() {
            const s = this.service?.staff.find((u) => String(u.id) === String(this.staffId));
            return s ? s.name : 'Cualquiera';
        },
        get stepLabels() {
            if (reschedule) return ['Día', 'Hora', 'Confirmar'];
            return this.needsStaffStep ? ['Servicio', 'Barbero', 'Día', 'Hora', 'Datos'] : ['Servicio', 'Día', 'Hora', 'Datos'];
        },
        get stepPos() {
            if (reschedule) return this.step - 3;
            return this.needsStaffStep || this.step < 2 ? this.step - 1 : this.step - 2;
        },

        // ---- Calendario ----
        get monthLabel() {
            return monthTitle(this.month);
        },
        get canPrev() {
            return this.month > (cfg.today || '').slice(0, 7);
        },
        get canNext() {
            return this.month < addDays(cfg.today, cfg.maxDays).slice(0, 7);
        },
        get cells() {
            const [y, m] = this.month.split('-').map(Number);
            const lead = (new Date(Date.UTC(y, m - 1, 1)).getUTCDay() + 6) % 7;
            const total = new Date(Date.UTC(y, m, 0)).getUTCDate();
            const out = [];
            for (let i = 0; i < lead; i++) out.push({ key: `b${i}`, blank: true });
            for (let n = 1; n <= total; n++) {
                const date = `${this.month}-${String(n).padStart(2, '0')}`;
                const info = this.monthDays ? this.monthDays[date] : null;
                const status = info ? info.status : 'closed';
                const selectable = !this.loading && (status === 'green' || status === 'yellow');
                out.push({
                    key: date,
                    blank: false,
                    date,
                    day: n,
                    status,
                    selectable,
                    today: date === cfg.today,
                    selected: date === this.date,
                    hint: STATUS_HINT[status],
                    cls: [
                        'pb-day',
                        `pb-day--${status}`,
                        date === cfg.today ? 'is-today' : '',
                        date === this.date ? 'is-selected' : '',
                        this.loading ? 'is-loading' : '',
                    ].join(' '),
                    aria: `${fmtAria(date)}, ${STATUS_TEXT[status]}`,
                });
            }
            return out;
        },
        // Desliza el mes hacia el lado del que viene (solo transform/opacity; CSS lo anula con reduced-motion).
        slideMonth(dir) {
            ['grid', 'label'].forEach((name) => {
                const el = this.$refs[name];
                if (!el) return;
                el.classList.remove('pb-slide-next', 'pb-slide-prev');
                void el.offsetWidth;
                el.classList.add(dir > 0 ? 'pb-slide-next' : 'pb-slide-prev');
            });
        },
        prevMonth() {
            if (!this.canPrev) return;
            this.month = shiftMonth(this.month, -1);
            this.slideMonth(-1);
            this.loadMonth();
        },
        nextMonth() {
            if (!this.canNext) return;
            this.month = shiftMonth(this.month, 1);
            this.slideMonth(1);
            this.loadMonth();
        },

        // Horas agrupadas; «i» es el orden global para el escalonado de la animación.
        get timeGroups() {
            const groups = [
                { key: 'am', label: 'Mañana', items: [] },
                { key: 'pm', label: 'Tarde', items: [] },
            ];
            this.times.forEach((t, i) => groups[parseInt(t, 10) < 14 ? 0 : 1].items.push({ t, i: Math.min(i, 14) }));
            return groups.filter((g) => g.items.length);
        },

        pickService(id) {
            this.serviceId = id;
            this.staffId = '';
            this.staffPicked = false;
            this.date = null;
            this.time = null;
            if (this.needsStaffStep) {
                this.step = 2;
            } else {
                this.month = cfg.today.slice(0, 7);
                this.loadMonth();
                this.step = 3;
            }
        },
        pickStaff(id) {
            this.staffId = id;
            this.staffPicked = true;
            this.date = null;
            this.time = null;
            this.month = cfg.today.slice(0, 7);
            this.loadMonth();
            this.step = 3;
        },
        async pickDate(d) {
            this.date = d;
            this.time = null;
            this.times = [];
            this.step = 4;
            this.timesLoading = true;
            this.failed = false;
            try {
                const params = new URLSearchParams({ date: d });
                if (!reschedule) {
                    params.set('service', this.serviceId);
                    if (this.staffId) params.set('staff', this.staffId);
                }
                const res = await fetch(`${cfg.slotsUrl}?${params}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
                if (!res.ok) throw new Error(String(res.status));
                this.times = (await res.json()).times || [];
            } catch {
                this.failed = true;
            } finally {
                this.timesLoading = false;
            }
        },
        pickTime(t) {
            this.time = t;
            this.step = 5;
        },
        back() {
            if (this.step === 5) this.step = 4;
            else if (this.step === 4) this.step = 3;
            else if (this.step === 3) this.step = this.needsStaffStep ? 2 : 1;
            else this.step = 1;
        },

        async loadMonth() {
            this.loading = true;
            this.failed = false;
            this.monthDays = null;
            const wanted = this.month;
            try {
                const params = new URLSearchParams({ month: wanted });
                if (!reschedule) {
                    params.set('service', this.serviceId);
                    if (this.staffId) params.set('staff', this.staffId);
                }
                const res = await fetch(`${cfg.monthUrl}?${params}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
                if (!res.ok) throw new Error(String(res.status));
                const json = await res.json();
                if (wanted === this.month) this.monthDays = json.days || {};
            } catch {
                this.failed = true;
            } finally {
                if (wanted === this.month) this.loading = false;
            }
        },
    };
}

// Formulario de cita manual en la agenda: pide las horas libres del día; con «forzar hora» permite escribirla.
export function agendaForm(cfg) {
    return {
        serviceId: cfg.old.service_id || '',
        staffId: cfg.old.staff_id || '',
        date: cfg.old.date || cfg.date,
        time: cfg.old.time || '',
        force: Boolean(cfg.old.force),
        times: [],
        loading: false,

        init() {
            this.load();
            ['serviceId', 'staffId', 'date'].forEach((k) => this.$watch(k, () => this.load()));
        },

        async load() {
            this.times = [];
            if (!this.serviceId || !this.date) return;
            this.loading = true;
            try {
                const params = new URLSearchParams({ service: this.serviceId, date: this.date });
                if (this.staffId) params.set('staff', this.staffId);
                const res = await fetch(`${cfg.slotsUrl}?${params}`, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
                if (res.ok) this.times = (await res.json()).times || [];
                if (this.time && !this.times.includes(this.time) && !this.force) this.time = '';
            } catch {
                this.times = [];
            } finally {
                this.loading = false;
            }
        },
    };
}

// Editor del horario semanal: varias franjas por día.
export function scheduleEditor(initial) {
    return {
        days: initial,
        add(day) {
            if (this.days[day].length < 6) this.days[day].push({ start: '10:00', end: '14:00' });
        },
        remove(day, i) {
            this.days[day].splice(i, 1);
        },
    };
}
