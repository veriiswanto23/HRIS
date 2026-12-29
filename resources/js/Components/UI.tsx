import React from 'react';
import { Link } from '@inertiajs/react';
import { AlertCircle, CheckCircle2, Info, X } from 'lucide-react';
import { cn } from '@/lib/format';
import type { PaginationLink } from '@/types';

export function Card({
    children,
    className,
}: {
    children: React.ReactNode;
    className?: string;
}) {
    return (
        <div
            className={cn(
                'rounded-xl border border-slate-200/90 bg-white shadow-[0_1px_2px_rgba(15,23,42,0.04)]',
                className,
            )}
        >
            {children}
        </div>
    );
}

export function CardHeader({
    title,
    description,
    action,
    className,
}: {
    title: string;
    description?: string;
    action?: React.ReactNode;
    className?: string;
}) {
    return (
        <div
            className={cn(
                'flex flex-col gap-3 border-b border-slate-100 px-5 py-4 sm:flex-row sm:items-center sm:justify-between',
                className,
            )}
        >
            <div>
                <h2 className="text-[15px] font-semibold tracking-tight text-slate-900">{title}</h2>
                {description && <p className="mt-0.5 text-[13px] text-slate-500">{description}</p>}
            </div>
            {action && <div className="shrink-0">{action}</div>}
        </div>
    );
}

export function StatCard({
    label,
    value,
    hint,
    icon: Icon,
    tone = 'default',
    href,
}: {
    label: string;
    value: string | number;
    hint?: string;
    icon: React.ComponentType<{ className?: string }>;
    tone?: 'default' | 'accent' | 'warning' | 'danger';
    href?: string;
}) {
    const iconWrap = {
        default: 'bg-slate-100 text-slate-700',
        accent: 'bg-teal-50 text-teal-700',
        warning: 'bg-amber-50 text-amber-700',
        danger: 'bg-rose-50 text-rose-700',
    }[tone];

    const content = (
        <div
            className={cn(
                'group flex h-full flex-col rounded-xl border border-slate-200/90 bg-white p-5 shadow-[0_1px_2px_rgba(15,23,42,0.04)] transition-all',
                href && 'hover:border-teal-300 hover:shadow-[0_4px_12px_rgba(15,45,62,0.06)]',
            )}
        >
            <div className="flex items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="text-[13px] font-medium text-slate-500">{label}</p>
                    <p
                        className={cn(
                            'mt-2 font-bold tracking-tight text-slate-900 tabular-nums whitespace-nowrap',
                            String(value).length > 10 ? 'text-[20px] xl:text-[21px]' : 'text-3xl',
                        )}
                    >
                        {value}
                    </p>
                    {hint && <p className="mt-1.5 text-[12px] text-slate-500">{hint}</p>}
                </div>
                <div className={cn('flex h-10 w-10 shrink-0 items-center justify-center rounded-lg', iconWrap)}>
                    <Icon className="h-5 w-5" />
                </div>
            </div>
        </div>
    );

    return href ? (
        <Link href={href} className="block h-full">
            {content}
        </Link>
    ) : (
        content
    );
}

export type BadgeTone = 'success' | 'warning' | 'danger' | 'info' | 'brand' | 'neutral';

export function Badge({
    children,
    tone = 'neutral',
    className,
}: {
    children: React.ReactNode;
    tone?: BadgeTone;
    className?: string;
}) {
    const styles: Record<BadgeTone, string> = {
        success: 'bg-emerald-50 text-emerald-700 ring-emerald-600/20',
        warning: 'bg-amber-50 text-amber-800 ring-amber-600/25',
        danger: 'bg-rose-50 text-rose-700 ring-rose-600/20',
        info: 'bg-sky-50 text-sky-700 ring-sky-600/20',
        brand: 'bg-[#0f2d3e]/10 text-[#0f2d3e] ring-[#0f2d3e]/20',
        neutral: 'bg-slate-100 text-slate-700 ring-slate-500/15',
    };

    return (
        <span
            className={cn(
                'inline-flex items-center gap-1 rounded-md px-2 py-0.5 text-[11.5px] font-medium ring-1 ring-inset whitespace-nowrap',
                styles[tone],
                className,
            )}
        >
            {children}
        </span>
    );
}

export function Button({
    variant = 'primary',
    size = 'md',
    className,
    type = 'button',
    ...props
}: React.ButtonHTMLAttributes<HTMLButtonElement> & {
    variant?: 'primary' | 'secondary' | 'danger' | 'ghost';
    size?: 'sm' | 'md';
}) {
    const variants = {
        primary: 'bg-[#0f2d3e] text-white hover:bg-[#164057] focus-visible:ring-[#0d9488] shadow-xs',
        secondary: 'bg-white text-slate-700 border border-slate-300 hover:bg-slate-50 focus-visible:ring-slate-400',
        danger: 'bg-rose-600 text-white hover:bg-rose-700 focus-visible:ring-rose-500 shadow-xs',
        ghost: 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
    };
    const sizes = {
        sm: 'px-3 py-1.5 text-[12.5px] rounded-lg',
        md: 'px-4 py-2 text-[13.5px] rounded-lg',
    };

    return (
        <button
            type={type}
            className={cn(
                'inline-flex items-center justify-center gap-1.5 font-medium transition-colors focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-offset-1 disabled:cursor-not-allowed disabled:opacity-55',
                variants[variant],
                sizes[size],
                className,
            )}
            {...props}
        />
    );
}

export function Field({
    label,
    error,
    required,
    hint,
    children,
    htmlFor,
}: {
    label: string;
    error?: string;
    required?: boolean;
    hint?: string;
    children: React.ReactNode;
    htmlFor?: string;
}) {
    return (
        <div className="space-y-1.5">
            <label htmlFor={htmlFor} className="block text-[13px] font-medium text-slate-700">
                {label}
                {required && <span className="ml-0.5 text-rose-500">*</span>}
            </label>
            {children}
            {hint && !error && <p className="text-[12px] text-slate-500">{hint}</p>}
            {error && <p className="text-[12px] font-medium text-rose-600">{error}</p>}
        </div>
    );
}

export const inputClass =
    'block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-[13.5px] text-slate-900 placeholder:text-slate-400 transition-colors focus:border-[#0d9488] focus:outline-none focus:ring-2 focus:ring-[#0d9488]/20 disabled:bg-slate-50 disabled:text-slate-500';

export function Modal({
    open,
    onClose,
    title,
    description,
    maxWidth = 'lg',
    children,
}: {
    open: boolean;
    onClose: () => void;
    title: string;
    description?: string;
    maxWidth?: 'md' | 'lg' | 'xl' | '2xl';
    children: React.ReactNode;
}) {
    if (!open) return null;

    const widths = {
        md: 'max-w-md',
        lg: 'max-w-lg',
        xl: 'max-w-xl',
        '2xl': 'max-w-2xl',
    }[maxWidth];

    return (
        <div
            className="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[2px]"
            role="dialog"
            aria-modal="true"
            aria-label={title}
        >
            <div
                className={cn(
                    'flex max-h-[92vh] w-full flex-col overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl',
                    widths,
                )}
            >
                <div className="flex items-start justify-between gap-4 border-b border-slate-100 px-6 py-4">
                    <div>
                        <h3 className="text-[16px] font-semibold text-slate-900">{title}</h3>
                        {description && <p className="mt-0.5 text-[13px] text-slate-500">{description}</p>}
                    </div>
                    <button
                        type="button"
                        onClick={onClose}
                        className="rounded-lg p-1.5 text-slate-400 transition-colors hover:bg-slate-100 hover:text-slate-700"
                        aria-label="Tutup dialog"
                    >
                        <X className="h-4 w-4" />
                    </button>
                </div>
                <div className="overflow-y-auto px-6 py-5">{children}</div>
            </div>
        </div>
    );
}

export function Pagination({
    links,
    from,
    to,
    total,
}: {
    links: PaginationLink[];
    from: number | null;
    to: number | null;
    total: number;
}) {
    if (total === 0) return null;

    return (
        <div className="flex flex-col items-center justify-between gap-3 border-t border-slate-100 px-5 py-3.5 sm:flex-row">
            <p className="text-[12.5px] text-slate-500 tabular-nums">
                Menampilkan <span className="font-medium text-slate-700">{from ?? 0}</span>–
                <span className="font-medium text-slate-700">{to ?? 0}</span> dari{' '}
                <span className="font-medium text-slate-700">{total}</span> data
            </p>
            <nav className="flex flex-wrap items-center gap-1" aria-label="Paginasi">
                {links.map((link, idx) => {
                    const label = link.label
                        .replace('pagination.previous', '‹ Sebelumnya')
                        .replace('pagination.next', 'Berikutnya ›')
                        .replace('&laquo; Previous', '‹ Sebelumnya')
                        .replace('Next &raquo;', 'Berikutnya ›')
                        .replace('&laquo; Sebelumnya', '‹ Sebelumnya')
                        .replace('Berikutnya &raquo;', 'Berikutnya ›')
                        .replace('&laquo;', '‹')
                        .replace('&raquo;', '›');

                    if (!link.url) {
                        return (
                            <span
                                key={idx}
                                className="rounded-md px-2.5 py-1.5 text-[12.5px] text-slate-300 select-none"
                            >
                                {label}
                            </span>
                        );
                    }

                    return (
                        <Link
                            key={idx}
                            href={link.url}
                            preserveScroll
                            className={cn(
                                'rounded-md px-2.5 py-1.5 text-[12.5px] font-medium transition-colors tabular-nums',
                                link.active
                                    ? 'bg-[#0f2d3e] text-white'
                                    : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900',
                            )}
                        >
                            {label}
                        </Link>
                    );
                })}
            </nav>
        </div>
    );
}

export function FlashBanner({
    type,
    message,
    onDismiss,
}: {
    type: 'success' | 'error' | 'warning';
    message: string;
    onDismiss: () => void;
}) {
    const config = {
        success: {
            wrap: 'border-emerald-200 bg-emerald-50 text-emerald-900',
            icon: <CheckCircle2 className="h-4 w-4 shrink-0 text-emerald-600" />,
        },
        error: {
            wrap: 'border-rose-200 bg-rose-50 text-rose-900',
            icon: <AlertCircle className="h-4 w-4 shrink-0 text-rose-600" />,
        },
        warning: {
            wrap: 'border-amber-200 bg-amber-50 text-amber-900',
            icon: <Info className="h-4 w-4 shrink-0 text-amber-600" />,
        },
    }[type];

    return (
        <div
            className={cn(
                'flex items-center justify-between gap-3 rounded-xl border px-4 py-3 text-[13.5px]',
                config.wrap,
            )}
            role="status"
        >
            <div className="flex items-center gap-2.5">
                {config.icon}
                <span>{message}</span>
            </div>
            <button
                type="button"
                onClick={onDismiss}
                className="rounded-md p-1 opacity-70 transition-opacity hover:opacity-100"
                aria-label="Tutup pesan"
            >
                <X className="h-4 w-4" />
            </button>
        </div>
    );
}

export function EmptyState({
    icon: Icon,
    title,
    description,
    action,
}: {
    icon: React.ComponentType<{ className?: string }>;
    title: string;
    description: string;
    action?: React.ReactNode;
}) {
    return (
        <div className="flex flex-col items-center justify-center px-6 py-14 text-center">
            <div className="flex h-12 w-12 items-center justify-center rounded-xl bg-slate-100 text-slate-400">
                <Icon className="h-6 w-6" />
            </div>
            <h3 className="mt-4 text-[14.5px] font-semibold text-slate-800">{title}</h3>
            <p className="mt-1 max-w-sm text-[13px] text-slate-500">{description}</p>
            {action && <div className="mt-4">{action}</div>}
        </div>
    );
}
