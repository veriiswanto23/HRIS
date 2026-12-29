import { useEffect, useMemo, useRef, useState } from 'react';
import { Check, ChevronDown, Search, X } from 'lucide-react';
import { cn } from '@/lib/format';

export interface ComboOption {
    value: string;
    label: string;
    group?: string;
}

/**
 * Multi-Select ComboBox (dropdown dengan pencarian, chip pilihan, pilih semua / hapus semua per grup).
 */
export function MultiSelectComboBox({
    options,
    value,
    onChange,
    placeholder = 'Pilih modul akses...',
    disabled = false,
}: {
    options: ComboOption[];
    value: string[];
    onChange: (next: string[]) => void;
    placeholder?: string;
    disabled?: boolean;
}) {
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const rootRef = useRef<HTMLDivElement>(null);

    useEffect(() => {
        const onDocClick = (e: MouseEvent) => {
            if (rootRef.current && !rootRef.current.contains(e.target as Node)) {
                setOpen(false);
            }
        };
        document.addEventListener('mousedown', onDocClick);
        return () => document.removeEventListener('mousedown', onDocClick);
    }, []);

    const selectedSet = useMemo(() => new Set(value), [value]);

    const filtered = useMemo(() => {
        const q = query.trim().toLowerCase();
        if (!q) return options;
        return options.filter(
            (opt) =>
                opt.label.toLowerCase().includes(q) ||
                (opt.group ?? '').toLowerCase().includes(q) ||
                opt.value.toLowerCase().includes(q),
        );
    }, [options, query]);

    const grouped = useMemo(() => {
        const map = new Map<string, ComboOption[]>();
        for (const opt of filtered) {
            const g = opt.group || 'Lainnya';
            const list = map.get(g) ?? [];
            list.push(opt);
            map.set(g, list);
        }
        return Array.from(map.entries());
    }, [filtered]);

    const toggle = (val: string) => {
        if (disabled) return;
        const next = selectedSet.has(val)
            ? value.filter((v) => v !== val)
            : [...value, val];
        onChange(next);
    };

    const toggleGroup = (items: ComboOption[]) => {
        if (disabled) return;
        const allSelected = items.every((i) => selectedSet.has(i.value));
        if (allSelected) {
            const removeSet = new Set(items.map((i) => i.value));
            onChange(value.filter((v) => !removeSet.has(v)));
        } else {
            const merged = new Set([...value, ...items.map((i) => i.value)]);
            onChange(Array.from(merged));
        }
    };

    const selectedOptions = options.filter((o) => selectedSet.has(o.value));

    return (
        <div ref={rootRef} className="relative w-full">
            <button
                type="button"
                disabled={disabled}
                onClick={() => setOpen((o) => !o)}
                className={cn(
                    'flex min-h-[42px] w-full items-center justify-between gap-2 rounded-lg border border-slate-300 bg-white px-3 py-2 text-left text-[13.5px] transition-colors focus:border-[#0d9488] focus:ring-2 focus:ring-[#0d9488]/20 focus:outline-none',
                    disabled && 'cursor-not-allowed bg-slate-50 text-slate-500',
                    open && 'border-[#0d9488] ring-2 ring-[#0d9488]/20',
                )}
            >
                <div className="flex flex-1 flex-wrap items-center gap-1.5">
                    {selectedOptions.length === 0 ? (
                        <span className="text-slate-400">{placeholder}</span>
                    ) : selectedOptions.length <= 5 ? (
                        selectedOptions.map((opt) => (
                            <span
                                key={opt.value}
                                className="inline-flex items-center gap-1 rounded-md bg-teal-50 px-2 py-0.5 text-[12px] font-medium text-teal-800 ring-1 ring-teal-600/20"
                            >
                                <span>{opt.label}</span>
                                {!disabled && (
                                    <span
                                        role="button"
                                        tabIndex={0}
                                        onClick={(e) => {
                                            e.stopPropagation();
                                            toggle(opt.value);
                                        }}
                                        onKeyDown={(e) => {
                                            if (e.key === 'Enter' || e.key === ' ') {
                                                e.preventDefault();
                                                e.stopPropagation();
                                                toggle(opt.value);
                                            }
                                        }}
                                        className="rounded hover:bg-teal-200/70"
                                        aria-label={`Hapus ${opt.label}`}
                                    >
                                        <X className="h-3 w-3" />
                                    </span>
                                )}
                            </span>
                        ))
                    ) : (
                        <span className="font-medium text-slate-800">
                            {selectedOptions.length} dari {options.length} modul dipilih
                        </span>
                    )}
                </div>
                <ChevronDown
                    className={cn(
                        'h-4 w-4 shrink-0 text-slate-400 transition-transform',
                        open && 'rotate-180',
                    )}
                />
            </button>

            {open && !disabled && (
                <div className="absolute z-40 mt-1.5 w-full overflow-hidden rounded-xl border border-slate-200 bg-white shadow-xl">
                    {/* Search + quick actions */}
                    <div className="border-b border-slate-100 p-2.5">
                        <div className="relative">
                            <Search className="absolute top-1/2 left-2.5 h-3.5 w-3.5 -translate-y-1/2 text-slate-400" />
                            <input
                                type="text"
                                value={query}
                                onChange={(e) => setQuery(e.target.value)}
                                placeholder="Cari modul..."
                                className="block w-full rounded-lg border border-slate-200 bg-slate-50 py-1.5 pr-3 pl-8 text-[12.5px] text-slate-800 focus:border-[#0d9488] focus:bg-white focus:outline-none"
                            />
                        </div>
                        <div className="mt-2 flex items-center justify-between text-[11.5px]">
                            <span className="text-slate-500">
                                Terpilih: <strong className="text-slate-800">{value.length}</strong> / {options.length}
                            </span>
                            <div className="flex gap-2">
                                <button
                                    type="button"
                                    onClick={() => onChange(options.map((o) => o.value))}
                                    className="font-medium text-teal-700 hover:underline"
                                >
                                    Pilih semua
                                </button>
                                <span className="text-slate-300">|</span>
                                <button
                                    type="button"
                                    onClick={() => onChange([])}
                                    className="font-medium text-rose-600 hover:underline"
                                >
                                    Kosongkan
                                </button>
                            </div>
                        </div>
                    </div>

                    {/* Options list */}
                    <div className="max-h-72 overflow-y-auto p-2">
                        {grouped.length === 0 ? (
                            <p className="py-6 text-center text-[12.5px] text-slate-400">
                                Modul tidak ditemukan.
                            </p>
                        ) : (
                            grouped.map(([group, items]) => {
                                const allGroupSelected = items.every((i) => selectedSet.has(i.value));
                                return (
                                    <div key={group} className="mb-2 last:mb-0">
                                        <div className="flex items-center justify-between px-2 py-1">
                                            <span className="text-[10.5px] font-semibold tracking-wider text-slate-400 uppercase">
                                                {group}
                                            </span>
                                            <button
                                                type="button"
                                                onClick={() => toggleGroup(items)}
                                                className="text-[11px] font-medium text-teal-700 hover:underline"
                                            >
                                                {allGroupSelected ? 'Lepas grup' : 'Pilih grup'}
                                            </button>
                                        </div>
                                        <div className="space-y-0.5">
                                            {items.map((opt) => {
                                                const checked = selectedSet.has(opt.value);
                                                return (
                                                    <button
                                                        key={opt.value}
                                                        type="button"
                                                        onClick={() => toggle(opt.value)}
                                                        className={cn(
                                                            'flex w-full items-center justify-between rounded-lg px-2.5 py-1.5 text-left text-[13px] transition-colors',
                                                            checked
                                                                ? 'bg-teal-50/80 font-medium text-[#0f2d3e]'
                                                                : 'text-slate-700 hover:bg-slate-50',
                                                        )}
                                                    >
                                                        <span>{opt.label}</span>
                                                        <span
                                                            className={cn(
                                                                'flex h-4 w-4 items-center justify-center rounded border',
                                                                checked
                                                                    ? 'border-[#0d9488] bg-[#0d9488] text-white'
                                                                    : 'border-slate-300 bg-white',
                                                            )}
                                                        >
                                                            {checked && <Check className="h-3 w-3" />}
                                                        </span>
                                                    </button>
                                                );
                                            })}
                                        </div>
                                    </div>
                                );
                            })
                        )}
                    </div>
                </div>
            )}
        </div>
    );
}
