<?php

namespace App\Services;

use App\Enums\PlacementChangeType;
use App\Models\Employee;
use App\Models\EmployeePlacement;
use App\Models\Region;
use App\Models\Site;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PlacementService
{
    /**
     * Memvalidasi konsistensi rantai organisasi: Office -> Region -> Site (nullable).
     *
     * @throws ValidationException
     */
    public function validateHierarchy(int $officeId, int $regionId, ?int $siteId): void
    {
        $region = Region::find($regionId);

        if (! $region || (int) $region->office_id !== $officeId) {
            throw ValidationException::withMessages([
                'region_id' => 'Wilayah yang dipilih tidak terhubung dengan kantor tersebut.',
            ]);
        }

        if ($siteId !== null) {
            $site = Site::find($siteId);

            if (! $site || (int) $site->region_id !== $regionId) {
                throw ValidationException::withMessages([
                    'site_id' => 'Site yang dipilih tidak terhubung dengan wilayah tersebut.',
                ]);
            }
        }
    }

    /**
     * Menempatkan karyawan (penempatan awal) atau melakukan mutasi.
     * Riwayat lama TIDAK PERNAH ditimpa/dihapus; penempatan lama ditutup dengan end_date
     * dan record baru dibuat secara atomik dalam transaksi DB.
     *
     * @param  array{
     *   office_id: int,
     *   region_id: int,
     *   site_id?: int|null,
     *   department_id: int,
     *   position_id: int,
     *   direct_supervisor_id?: int|null,
     *   start_date: string,
     *   change_type?: string,
     *   reason?: string|null
     * }  $data
     *
     * @throws ValidationException
     */
    public function assignOrMutate(Employee $employee, array $data, User $actor): EmployeePlacement
    {
        $officeId = (int) $data['office_id'];
        $regionId = (int) $data['region_id'];
        $siteId = isset($data['site_id']) && $data['site_id'] !== '' ? (int) $data['site_id'] : null;
        $departmentId = (int) $data['department_id'];
        $positionId = (int) $data['position_id'];
        $directSupervisorId = isset($data['direct_supervisor_id']) && $data['direct_supervisor_id'] !== ''
            ? (int) $data['direct_supervisor_id']
            : null;
        $startDate = Carbon::parse($data['start_date'])->startOfDay();
        $changeType = PlacementChangeType::tryFrom($data['change_type'] ?? 'mutasi') ?? PlacementChangeType::MUTASI;
        $reason = $data['reason'] ?? null;

        if ($directSupervisorId === (int) $employee->id) {
            throw ValidationException::withMessages([
                'direct_supervisor_id' => 'Karyawan tidak dapat menjadi atasan langsung bagi dirinya sendiri.',
            ]);
        }

        $this->validateHierarchy($officeId, $regionId, $siteId);

        return DB::transaction(function () use (
            $employee,
            $officeId,
            $regionId,
            $siteId,
            $departmentId,
            $positionId,
            $directSupervisorId,
            $startDate,
            $changeType,
            $reason,
            $actor,
        ): EmployeePlacement {
            // Kunci baris karyawan agar mutasi paralel tidak menciptakan 2 penempatan aktif
            $lockedEmployee = Employee::whereKey($employee->id)->lockForUpdate()->firstOrFail();

            $activePlacement = EmployeePlacement::where('employee_id', $lockedEmployee->id)
                ->where('is_active', true)
                ->lockForUpdate()
                ->first();

            $oldSnapshot = null;

            if ($activePlacement) {
                $oldStart = Carbon::parse($activePlacement->start_date)->startOfDay();

                if ($startDate->lt($oldStart)) {
                    throw ValidationException::withMessages([
                        'start_date' => 'Tanggal mulai penempatan baru tidak boleh sebelum tanggal mulai penempatan aktif ('.$oldStart->format('d/m/Y').').',
                    ]);
                }

                // Tutup penempatan lama: sehari sebelum mulai baru, atau sama dengan start_date bila mutasi di hari yang sama
                $closedEndDate = $startDate->gt($oldStart)
                    ? $startDate->copy()->subDay()->format('Y-m-d')
                    : $oldStart->format('Y-m-d');

                $oldSnapshot = [
                    'placement_id' => $activePlacement->id,
                    'office_id' => $activePlacement->office_id,
                    'region_id' => $activePlacement->region_id,
                    'site_id' => $activePlacement->site_id,
                    'department_id' => $activePlacement->department_id,
                    'position_id' => $activePlacement->position_id,
                    'direct_supervisor_id' => $activePlacement->direct_supervisor_id,
                    'start_date' => $activePlacement->start_date?->format('Y-m-d'),
                    'end_date' => $closedEndDate,
                    'is_active' => false,
                ];

                $activePlacement->update([
                    'end_date' => $closedEndDate,
                    'is_active' => false,
                ]);
            }

            $newPlacement = EmployeePlacement::create([
                'employee_id' => $lockedEmployee->id,
                'office_id' => $officeId,
                'region_id' => $regionId,
                'site_id' => $siteId,
                'department_id' => $departmentId,
                'position_id' => $positionId,
                'direct_supervisor_id' => $directSupervisorId,
                'start_date' => $startDate->format('Y-m-d'),
                'end_date' => null,
                'is_active' => true,
                'change_type' => $activePlacement ? $changeType : PlacementChangeType::AWAL,
                'reason' => $reason,
                'created_by' => $actor->id,
            ]);

            $lockedEmployee->update([
                'department_id' => $departmentId,
                'position_id' => $positionId,
                'direct_supervisor_id' => $directSupervisorId,
            ]);

            AuditLogger::log(
                action: $activePlacement ? 'mutated' : 'placement_created',
                auditable: $lockedEmployee,
                oldValues: $oldSnapshot,
                newValues: [
                    'placement_id' => $newPlacement->id,
                    'office_id' => $newPlacement->office_id,
                    'region_id' => $newPlacement->region_id,
                    'site_id' => $newPlacement->site_id,
                    'department_id' => $newPlacement->department_id,
                    'position_id' => $newPlacement->position_id,
                    'direct_supervisor_id' => $newPlacement->direct_supervisor_id,
                    'start_date' => $newPlacement->start_date?->format('Y-m-d'),
                    'change_type' => $newPlacement->change_type->value,
                    'reason' => $newPlacement->reason,
                    'is_active' => true,
                ],
                description: $activePlacement
                    ? "Mutasi penempatan ({$newPlacement->change_type->label()}) karyawan {$lockedEmployee->full_name}"
                    : "Penempatan awal karyawan {$lockedEmployee->full_name}",
                actor: $actor,
            );

            return $newPlacement;
        });
    }
}
