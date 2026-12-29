import Swal, { type SweetAlertIcon } from 'sweetalert2';

const baseModalClasses = {
    popup: '!rounded-2xl !border !border-slate-200/90 !bg-white !p-6 !shadow-2xl !font-sans',
    title: '!text-[18px] !font-bold !text-slate-900 !pt-2',
    htmlContainer: '!text-[13.5px] !leading-relaxed !text-slate-600 !mt-1.5',
    actions: '!mt-5 !gap-2.5 !flex-wrap',
    cancelButton:
        'inline-flex items-center justify-center rounded-xl border border-slate-300 bg-white px-4 py-2 text-[13px] font-semibold text-slate-700 transition hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-slate-300',
    input: '!rounded-xl !border !border-slate-300 !text-[13.5px] !text-slate-800 !px-3.5 !py-2.5 focus:!border-[#0d9488] focus:!ring-2 focus:!ring-[#0d9488]/20 !shadow-none',
};

const toastBase = Swal.mixin({
    toast: true,
    position: 'top-end',
    showConfirmButton: false,
    showCloseButton: true,
    timer: 3800,
    timerProgressBar: true,
    didOpen: (toast) => {
        toast.onmouseenter = Swal.stopTimer;
        toast.onmouseleave = Swal.resumeTimer;
    },
    customClass: {
        popup: '!rounded-xl !border !border-slate-200 !bg-white !shadow-lg !px-4 !py-3 !font-sans !max-w-sm',
        title: '!text-[13.5px] !font-semibold !text-slate-900 !m-0 !leading-snug',
        htmlContainer: '!text-[12.5px] !text-slate-600 !m-0 !mt-0.5 !leading-snug',
        timerProgressBar: '!bg-[#0d9488]',
        closeButton: '!text-slate-400 hover:!text-slate-700',
    },
});

export function toastSuccess(message: string, title = 'Berhasil') {
    return toastBase.fire({
        icon: 'success',
        title,
        text: message,
        iconColor: '#0d9488',
    });
}

export function toastError(message: string, title = 'Terjadi Kesalahan') {
    return toastBase.fire({
        icon: 'error',
        title,
        text: message,
        timer: 5200,
        iconColor: '#e11d48',
        customClass: {
            popup: '!rounded-xl !border !border-rose-200 !bg-white !shadow-lg !px-4 !py-3 !font-sans !max-w-sm',
            title: '!text-[13.5px] !font-semibold !text-rose-900 !m-0 !leading-snug',
            htmlContainer: '!text-[12.5px] !text-slate-600 !m-0 !mt-0.5 !leading-snug',
            timerProgressBar: '!bg-rose-500',
            closeButton: '!text-slate-400 hover:!text-slate-700',
        },
    });
}

export function toastWarning(message: string, title = 'Perhatian') {
    return toastBase.fire({
        icon: 'warning',
        title,
        text: message,
        timer: 4500,
        iconColor: '#d97706',
        customClass: {
            popup: '!rounded-xl !border !border-amber-200 !bg-white !shadow-lg !px-4 !py-3 !font-sans !max-w-sm',
            title: '!text-[13.5px] !font-semibold !text-amber-900 !m-0 !leading-snug',
            htmlContainer: '!text-[12.5px] !text-slate-600 !m-0 !mt-0.5 !leading-snug',
            timerProgressBar: '!bg-amber-500',
            closeButton: '!text-slate-400 hover:!text-slate-700',
        },
    });
}

export function toastInfo(message: string, title = 'Informasi') {
    return toastBase.fire({
        icon: 'info',
        title,
        text: message,
        iconColor: '#0284c7',
    });
}

export async function confirmAction(options: {
    title: string;
    text?: string;
    confirmText?: string;
    cancelText?: string;
    icon?: SweetAlertIcon;
    tone?: 'primary' | 'danger' | 'warning';
}): Promise<boolean> {
    const toneClass =
        options.tone === 'danger'
            ? 'bg-rose-600 hover:bg-rose-700 focus:ring-rose-300 text-white'
            : options.tone === 'warning'
              ? 'bg-amber-600 hover:bg-amber-700 focus:ring-amber-300 text-white'
              : 'bg-[#0f2d3e] hover:bg-[#173f56] focus:ring-teal-300 text-white';

    const result = await Swal.fire({
        title: options.title,
        text: options.text,
        icon: options.icon ?? (options.tone === 'danger' ? 'warning' : 'question'),
        iconColor: options.tone === 'danger' ? '#e11d48' : options.tone === 'warning' ? '#d97706' : '#0d9488',
        showCancelButton: true,
        confirmButtonText: options.confirmText ?? 'Ya, Lanjutkan',
        cancelButtonText: options.cancelText ?? 'Batal',
        reverseButtons: true,
        focusCancel: options.tone === 'danger',
        buttonsStyling: false,
        customClass: {
            ...baseModalClasses,
            confirmButton: `inline-flex items-center justify-center rounded-xl px-4 py-2 text-[13px] font-semibold shadow-sm transition focus:outline-none focus:ring-2 ${toneClass}`,
        },
    });

    return result.isConfirmed;
}

export async function confirmDelete(options: {
    itemName: string;
    actionLabel?: string;
    text?: string;
    confirmText?: string;
}): Promise<boolean> {
    const verb = options.actionLabel ?? 'Hapus';
    return confirmAction({
        title: `${verb} "${options.itemName}"?`,
        text: options.text ?? 'Pastikan tindakan ini sudah benar sebelum melanjutkan.',
        confirmText: options.confirmText ?? `Ya, ${verb}`,
        cancelText: 'Batal',
        icon: 'warning',
        tone: 'danger',
    });
}

export async function promptText(options: {
    title: string;
    text?: string;
    inputPlaceholder?: string;
    confirmText?: string;
    cancelText?: string;
    required?: boolean;
    minLength?: number;
    tone?: 'primary' | 'danger' | 'warning';
}): Promise<string | null> {
    const toneClass =
        options.tone === 'danger'
            ? 'bg-rose-600 hover:bg-rose-700 focus:ring-rose-300 text-white'
            : options.tone === 'warning'
              ? 'bg-amber-600 hover:bg-amber-700 focus:ring-amber-300 text-white'
              : 'bg-[#0f2d3e] hover:bg-[#173f56] focus:ring-teal-300 text-white';

    const result = await Swal.fire({
        title: options.title,
        text: options.text,
        input: 'textarea',
        inputPlaceholder: options.inputPlaceholder ?? 'Tulis catatan di sini...',
        showCancelButton: true,
        confirmButtonText: options.confirmText ?? 'Kirim',
        cancelButtonText: options.cancelText ?? 'Batal',
        reverseButtons: true,
        buttonsStyling: false,
        customClass: {
            ...baseModalClasses,
            confirmButton: `inline-flex items-center justify-center rounded-xl px-4 py-2 text-[13px] font-semibold shadow-sm transition focus:outline-none focus:ring-2 ${toneClass}`,
        },
        inputValidator: (value) => {
            const trimmed = (value ?? '').trim();
            if (options.required && !trimmed) {
                return 'Wajib diisi sebelum melanjutkan.';
            }
            if (options.minLength && trimmed.length < options.minLength) {
                return `Minimal ${options.minLength} karakter.`;
            }
            return null;
        },
    });

    if (!result.isConfirmed) {
        return null;
    }

    return String(result.value ?? '').trim();
}
