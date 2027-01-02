export type UserRole =
    | 'super_admin'
    | 'hr'
    | 'finance'
    | 'teknisi_cam_gps'
    | 'control_room'
    | 'command_center';

export interface AuthPermissions {
    can_manage_organization: boolean;
    can_manage_employees: boolean;
    can_view_sensitive_data: boolean;
    can_view_audit_logs: boolean;
    can_manage_users: boolean;
    has_global_visibility: boolean;
}

export interface AuthUser {
    id: number;
    name: string;
    email: string;
    role: UserRole;
    role_label: string;
    employee_id: number | null;
    must_change_password: boolean;
    permissions: AuthPermissions;
    allowed_modules?: string[];
    unread_notifications_count?: number;
}

export interface SharedProps {
    auth: {
        user: AuthUser | null;
    };
    flash: {
        success: string | null;
        error: string | null;
        warning: string | null;
    };
    app: {
        name: string;
        timezone: string;
        session_lifetime_minutes: number;
    };
    company?: {
        name: string;
        tagline: string | null;
        full_address: string;
        phone: string | null;
        email: string | null;
        website: string | null;
        logo_url: string | null;
        favicon_url: string | null;
    };
    [key: string]: unknown;
}

export interface SelectOption {
    value: string;
    label: string;
}

export interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

export interface Paginated<T> {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: PaginationLink[];
}

export interface Office {
    id: number;
    code: string;
    name: string;
    address?: string | null;
    phone?: string | null;
    is_active: boolean;
    regions_count?: number;
    active_placements_count?: number;
}

export interface Region {
    id: number;
    office_id: number;
    code: string;
    name: string;
    description?: string | null;
    is_active: boolean;
    office?: Pick<Office, 'id' | 'code' | 'name'>;
    sites_count?: number;
    active_placements_count?: number;
}

export interface Site {
    id: number;
    region_id: number;
    code: string;
    name: string;
    address: string;
    latitude: string | number;
    longitude: string | number;
    attendance_radius_meters: number;
    schedule_type?: 'shift' | 'non_shift';
    supervisor_user_id: number | null;
    is_active: boolean;
    region?: {
        id: number;
        office_id: number;
        code: string;
        name: string;
        office?: { id: number; code: string; name: string };
    };
    supervisor?: { id: number; name: string; email: string } | null;
    active_placements_count?: number;
}

export interface Department {
    id: number;
    code: string;
    name: string;
    description?: string | null;
    is_active: boolean;
    positions_count?: number;
    employees_count?: number;
}

export interface Position {
    id: number;
    department_id: number | null;
    code: string;
    name: string;
    level: number;
    is_active: boolean;
    department?: { id: number; code: string; name: string } | null;
    employees_count?: number;
}

export interface PlacementSummary {
    id: number;
    office_id: number;
    office_name: string | null;
    region_id: number;
    region_name: string | null;
    site_id: number | null;
    site_name: string | null;
    department_id?: number;
    department_name: string | null;
    position_id?: number;
    position_name: string | null;
    direct_supervisor_name?: string | null;
    start_date: string | null;
    end_date: string | null;
    is_active?: boolean;
    change_type: string | null;
    change_type_label?: string | null;
    reason?: string | null;
    created_by_name?: string | null;
}

export interface ContractRecord {
    id: number;
    contract_type: 'PKWT' | 'PKWTT';
    contract_number: string | null;
    start_date: string | null;
    end_date: string | null;
    notes: string | null;
    is_active: boolean;
    created_by_name: string | null;
}

export interface Employee {
    id: number;
    employee_number: string;
    full_name: string;
    email: string | null;
    phone: string | null;
    birth_date: string | null;
    address: string | null;
    join_date: string;
    status: 'aktif' | 'nonaktif' | 'resign' | 'habis_kontrak';
    status_label: string;
    contract_type: 'PKWT' | 'PKWTT';
    contract_start_date: string;
    contract_end_date: string | null;
    department_id: number;
    department: { id: number; code: string; name: string } | null;
    position_id: number;
    position: { id: number; code: string; name: string } | null;
    direct_supervisor_id: number | null;
    direct_supervisor: { id: number; employee_number: string; full_name: string } | null;
    active_placement: PlacementSummary | null;
    deleted_at: string | null;
    nik_ktp_masked?: string | null;
    sensitive_visible?: boolean;
    nik_ktp?: string | null;
    npwp?: string | null;
    bpjs_number?: string | null;
    bank_name?: string | null;
    bank_account_name?: string | null;
    bank_account_number?: string | null;
}

export interface AuditLogEntry {
    id: number;
    user_name: string;
    user_email: string | null;
    user_role: string | null;
    action: string;
    auditable_type: string;
    auditable_id: number | null;
    description: string | null;
    old_values: Record<string, unknown> | null;
    new_values: Record<string, unknown> | null;
    ip_address: string | null;
    created_at: string | null;
}
