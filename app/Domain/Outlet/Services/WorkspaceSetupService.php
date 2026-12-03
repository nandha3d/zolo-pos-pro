<?php

namespace App\Domain\Outlet\Services;

use App\Domain\Identity\Services\RbacService;
use App\Domain\Security\Services\SafeUrlValidator;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Shared setup mutations for areas, counters, printers, dining tables, and
 * internal reservations with tenant/outlet scoping and SSRF target validation.
 */
final class WorkspaceSetupService
{
    public function __construct(
        private readonly RbacService $audit,
        private readonly SafeUrlValidator $urlValidator,
    ) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function createOutlet(int $companyId, int $actorId, array $input): int
    {
        return DB::transaction(function () use ($companyId, $actorId, $input): int {
            $seq = ((int) DB::table('tbl_outlets')->where('company_id', $companyId)->count()) + 1;
            $code = trim((string) ($input['outlet_code'] ?? ''));
            if ($code === '') {
                $code = 'BR-'.str_pad((string) $seq, 3, '0', STR_PAD_LEFT);
            }

            $id = (int) DB::table('tbl_outlets')->insertGetId([
                'outlet_code' => $code,
                'outlet_name' => trim((string) $input['outlet_name']),
                'phone' => trim((string) ($input['phone'] ?? '')),
                'email' => trim((string) ($input['email'] ?? '')),
                'address' => trim((string) ($input['address'] ?? '')),
                'active_status' => 'active',
                'company_id' => $companyId,
                'del_status' => 'Live',
            ]);

            $membershipId = DB::table('tenant_memberships')
                ->where('company_id', $companyId)
                ->where('user_id', $actorId)
                ->where('state', 'active')
                ->whereNull('revoked_at')
                ->value('id');
            if ($membershipId !== null) {
                DB::table('tenant_membership_outlets')->insertOrIgnore([
                    'company_id' => $companyId,
                    'membership_id' => (int) $membershipId,
                    'outlet_id' => $id,
                    'created_at' => now(),
                ]);
            }

            $this->audit->recordAudit($actorId, 'Outlet Created', trim((string) $input['outlet_name']), $id);

            return $id;
        }, 3);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function updateOutlet(int $companyId, int $outletId, int $actorId, array $input): void
    {
        DB::transaction(function () use ($companyId, $outletId, $actorId, $input): void {
            $updated = DB::table('tbl_outlets')
                ->where('id', $outletId)
                ->where('company_id', $companyId)
                ->where('del_status', 'Live')
                ->update([
                    'outlet_name' => trim((string) $input['outlet_name']),
                    'outlet_code' => trim((string) ($input['outlet_code'] ?? '')),
                    'phone' => trim((string) ($input['phone'] ?? '')),
                    'email' => trim((string) ($input['email'] ?? '')),
                    'address' => trim((string) ($input['address'] ?? '')),
                    'active_status' => in_array((string) ($input['active_status'] ?? 'active'), ['active', 'inactive'], true)
                        ? (string) $input['active_status']
                        : 'active',
                ]);
            abort_if($updated === 0, 404);
            $this->audit->recordAudit($actorId, 'Outlet Updated', trim((string) $input['outlet_name']), $outletId);
        }, 3);
    }

    public function createArea(int $companyId, int $outletId, int $actorId, string $areaName): int
    {
        return DB::transaction(function () use ($companyId, $outletId, $actorId, $areaName): int {
            $this->assertOutletExists($companyId, $outletId);

            $id = (int) DB::table('tbl_areas')->insertGetId([
                'area_name' => trim($areaName),
                'outlet_id' => $outletId,
                'company_id' => $companyId,
                'del_status' => 'Live',
            ]);

            $this->audit->recordAudit($actorId, 'Area Created', trim($areaName), $outletId);

            return $id;
        }, 3);
    }

    public function updateArea(int $companyId, int $outletId, int $actorId, int $areaId, string $areaName): void
    {
        DB::transaction(function () use ($companyId, $outletId, $actorId, $areaId, $areaName): void {
            $updated = DB::table('tbl_areas')
                ->where('id', $areaId)
                ->where('company_id', $companyId)
                ->where('outlet_id', $outletId)
                ->where('del_status', 'Live')
                ->update(['area_name' => trim($areaName)]);
            abort_if($updated === 0, 404);
            $this->audit->recordAudit($actorId, 'Area Updated', trim($areaName), $outletId);
        }, 3);
    }

    public function archiveArea(int $companyId, int $outletId, int $actorId, int $areaId): void
    {
        DB::transaction(function () use ($companyId, $outletId, $actorId, $areaId): void {
            $updated = DB::table('tbl_areas')
                ->where('id', $areaId)
                ->where('company_id', $companyId)
                ->where('outlet_id', $outletId)
                ->where('del_status', 'Live')
                ->update(['del_status' => 'Deleted']);
            abort_if($updated === 0, 404);
            $this->audit->recordAudit($actorId, 'Area Archived', "ID {$areaId}", $outletId);
        }, 3);
    }

    public function archiveCounter(int $companyId, int $outletId, int $actorId, int $counterId): void
    {
        DB::transaction(function () use ($companyId, $outletId, $actorId, $counterId): void {
            $updated = DB::table('tbl_counters')
                ->where('id', $counterId)
                ->where('company_id', $companyId)
                ->where('outlet_id', (string) $outletId)
                ->where('del_status', 'Live')
                ->update(['del_status' => 'Deleted']);
            abort_if($updated === 0, 404);
            $this->audit->recordAudit($actorId, 'Counter Archived', "ID {$counterId}", $outletId);
        }, 3);
    }

    public function archivePrinter(int $companyId, int $outletId, int $actorId, int $printerId): void
    {
        DB::transaction(function () use ($companyId, $outletId, $actorId, $printerId): void {
            $updated = DB::table('tbl_printers')
                ->where('id', $printerId)
                ->where('company_id', $companyId)
                ->where('outlet_id', $outletId)
                ->where('del_status', 'Live')
                ->update(['del_status' => 'Deleted']);
            abort_if($updated === 0, 404);
            $this->audit->recordAudit($actorId, 'Printer Archived', "ID {$printerId}", $outletId);
        }, 3);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function updateTable(int $companyId, int $outletId, int $actorId, int $tableId, array $input): void
    {
        $areaId = isset($input['area']) && $input['area'] !== '' ? (int) $input['area'] : null;

        DB::transaction(function () use ($companyId, $outletId, $actorId, $tableId, $input, $areaId): void {
            $this->assertOutletExists($companyId, $outletId);
            if ($areaId !== null) {
                $areaExists = DB::table('tbl_areas')
                    ->where('id', $areaId)
                    ->where('company_id', $companyId)
                    ->where('outlet_id', $outletId)
                    ->where('del_status', 'Live')
                    ->exists();
                if (! $areaExists) {
                    throw ValidationException::withMessages(['area' => ['Selected area does not belong to this outlet.']]);
                }
            }

            $updated = DB::table('tbl_tables')
                ->where('id', $tableId)
                ->where('company_id', $companyId)
                ->where('outlet_id', $outletId)
                ->where('del_status', 'Live')
                ->update([
                    'name' => trim((string) $input['name']),
                    'sit_capacity' => (string) $input['sit_capacity'],
                    'area' => $areaId,
                    'position' => (string) ($input['position'] ?? 'Center'),
                ]);
            abort_if($updated === 0, 404);
            $this->audit->recordAudit($actorId, 'Table Updated', trim((string) $input['name']), $outletId);
        }, 3);
    }

    public function archiveTable(int $companyId, int $outletId, int $actorId, int $tableId): void
    {
        DB::transaction(function () use ($companyId, $outletId, $actorId, $tableId): void {
            $updated = DB::table('tbl_tables')
                ->where('id', $tableId)
                ->where('company_id', $companyId)
                ->where('outlet_id', $outletId)
                ->where('del_status', 'Live')
                ->update(['del_status' => 'Deleted']);
            abort_if($updated === 0, 404);
            $this->audit->recordAudit($actorId, 'Table Archived', "ID {$tableId}", $outletId);
        }, 3);
    }

    public function updateReservationStatus(int $companyId, int $outletId, int $actorId, int $reservationId, string $status): void
    {
        DB::transaction(function () use ($companyId, $outletId, $actorId, $reservationId, $status): void {
            $updated = DB::table('tbl_reservations')
                ->where('id', $reservationId)
                ->where('company_id', $companyId)
                ->where('outlet_id', $outletId)
                ->where('del_status', 'Live')
                ->update(['status' => $status]);
            abort_if($updated === 0, 404);
            $this->audit->recordAudit($actorId, 'Reservation Status Updated', "#{$reservationId} -> {$status}", $outletId);
        }, 3);
    }

    public function archiveReservation(int $companyId, int $outletId, int $actorId, int $reservationId): void
    {
        DB::transaction(function () use ($companyId, $outletId, $actorId, $reservationId): void {
            $updated = DB::table('tbl_reservations')
                ->where('id', $reservationId)
                ->where('company_id', $companyId)
                ->where('outlet_id', $outletId)
                ->where('del_status', 'Live')
                ->update(['del_status' => 'Deleted']);
            abort_if($updated === 0, 404);
            $this->audit->recordAudit($actorId, 'Reservation Archived', "ID {$reservationId}", $outletId);
        }, 3);
    }

    public function createCounter(int $companyId, int $outletId, int $actorId, string $name, int $billPrinterId = 0): int
    {
        return DB::transaction(function () use ($companyId, $outletId, $actorId, $name, $billPrinterId): int {
            $this->assertOutletExists($companyId, $outletId);

            if ($billPrinterId > 0) {
                $printerValid = DB::table('tbl_printers')
                    ->where('id', $billPrinterId)
                    ->where('company_id', $companyId)
                    ->where('outlet_id', $outletId)
                    ->where('del_status', 'Live')
                    ->exists();
                if (! $printerValid) {
                    throw ValidationException::withMessages(['bill_printer_id' => ['Selected printer does not belong to this outlet.']]);
                }
            }

            $id = (int) DB::table('tbl_counters')->insertGetId([
                'name' => trim($name),
                'outlet_id' => (string) $outletId,
                'bill_printer_id' => $billPrinterId,
                'user_id' => $actorId,
                'company_id' => $companyId,
                'del_status' => 'Live',
            ]);

            $this->audit->recordAudit($actorId, 'Counter Created', trim($name), $outletId);

            return $id;
        }, 3);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function createPrinter(int $companyId, int $outletId, int $actorId, array $input): int
    {
        $ip = isset($input['printer_ip_address']) ? trim((string) $input['printer_ip_address']) : '';
        $path = isset($input['path']) ? trim((string) $input['path']) : '';

        $this->validatePrinterNetworkTarget($ip, $path);

        return DB::transaction(function () use ($companyId, $outletId, $actorId, $input, $ip, $path): int {
            $this->assertOutletExists($companyId, $outletId);

            $id = (int) DB::table('tbl_printers')->insertGetId([
                'title' => trim((string) $input['title']),
                'type' => trim((string) $input['type']),
                'printer_ip_address' => $ip,
                'printer_port' => isset($input['printer_port']) ? trim((string) $input['printer_port']) : '',
                'path' => $path,
                'company_id' => $companyId,
                'outlet_id' => $outletId,
                'open_cash_drawer_when_printing_invoice' => (string) ($input['open_cash_drawer_when_printing_invoice'] ?? 'No'),
                'del_status' => 'Live',
            ]);

            $this->audit->recordAudit($actorId, 'Printer Created', trim((string) $input['title']), $outletId);

            return $id;
        }, 3);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function createTable(int $companyId, int $outletId, int $actorId, array $input): int
    {
        $areaId = isset($input['area']) && $input['area'] !== '' ? (int) $input['area'] : null;

        return DB::transaction(function () use ($companyId, $outletId, $actorId, $input, $areaId): int {
            $this->assertOutletExists($companyId, $outletId);

            if ($areaId !== null) {
                $areaExists = DB::table('tbl_areas')
                    ->where('id', $areaId)
                    ->where('company_id', $companyId)
                    ->where('outlet_id', $outletId)
                    ->where('del_status', 'Live')
                    ->exists();
                if (! $areaExists) {
                    throw ValidationException::withMessages(['area' => ['Selected area does not belong to this outlet.']]);
                }
            }

            $id = (int) DB::table('tbl_tables')->insertGetId([
                'name' => trim((string) $input['name']),
                'sit_capacity' => (string) $input['sit_capacity'],
                'area' => $areaId,
                'position' => (string) ($input['position'] ?? 'Center'),
                'user_id' => $actorId,
                'outlet_id' => $outletId,
                'company_id' => $companyId,
                'del_status' => 'Live',
            ]);

            $this->audit->recordAudit($actorId, 'Table Created', trim((string) $input['name']), $outletId);

            return $id;
        }, 3);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function createReservation(int $companyId, int $outletId, int $actorId, array $input): int
    {
        return DB::transaction(function () use ($companyId, $outletId, $actorId, $input): int {
            $this->assertOutletExists($companyId, $outletId);

            $id = (int) DB::table('tbl_reservations')->insertGetId([
                'company_id' => $companyId,
                'outlet_id' => $outletId,
                'name' => trim((string) $input['name']),
                'phone' => trim((string) $input['phone']),
                'email' => isset($input['email']) ? trim((string) $input['email']) : null,
                'number_of_guest' => (int) $input['number_of_guest'],
                'reservation_date' => (string) $input['reservation_date'],
                'reservation_time' => trim((string) $input['reservation_time']),
                'special_request' => isset($input['special_request']) ? trim((string) $input['special_request']) : null,
                'status' => 'Confirmed',
                'del_status' => 'Live',
            ]);

            $this->audit->recordAudit($actorId, 'Reservation Created', trim((string) $input['name']), $outletId);

            return $id;
        }, 3);
    }

    public function validatePrinterNetworkTarget(string $ipAddress, string $path): void
    {
        if ($ipAddress !== '') {
            if (filter_var($ipAddress, FILTER_VALIDATE_IP) === false) {
                throw ValidationException::withMessages(['printer_ip_address' => ['Printer IP address must be a valid IPv4 or IPv6 address.']]);
            }

            if ($this->isForbiddenInternalIp($ipAddress)) {
                throw ValidationException::withMessages(['printer_ip_address' => ['Loopback, link-local, metadata, and unspecified printer IPs are forbidden.']]);
            }
        }

        if ($path !== '') {
            $lower = strtolower($path);
            if (str_contains($lower, '@')) {
                throw ValidationException::withMessages(['path' => ['Embedded credentials in printer path are forbidden.']]);
            }

            if (preg_match('/^(file|gopher|php|phar|ftp|dict|ldap):\/\//i', $path) === 1) {
                throw ValidationException::withMessages(['path' => ['Unsupported or unsafe printer URI scheme.']]);
            }

            if (preg_match('/^https?:\/\//i', $path) === 1) {
                $this->urlValidator->assertSafeOutboundUrl($path);
            }
        }
    }

    private function isForbiddenInternalIp(string $ip): bool
    {
        // Reject loopback (127.0.0.0/8, ::1), unspecified (0.0.0.0, ::), link-local/metadata (169.254.0.0/16, fe80::/10)
        // while allowing RFC1918 private LAN ranges used by local thermal receipt/KOT printers.
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false) {
            if (
                str_starts_with($ip, '127.')
                || str_starts_with($ip, '0.')
                || str_starts_with($ip, '169.254.')
                || str_starts_with($ip, '255.')
            ) {
                return true;
            }

            $long = ip2long($ip);
            if ($long === false) {
                return true;
            }

            $unsigned = (float) sprintf('%u', $long);

            // 224.0.0.0/4 multicast + 240.0.0.0/4 reserved
            return $unsigned >= 3758096384;
        }

        $packed = @inet_pton($ip);
        if ($packed === false) {
            return true;
        }

        $hex = bin2hex($packed);
        // :: (unspecified), ::1 (loopback), fe80..febf (link-local), ff.. (multicast)
        if (
            $hex === str_repeat('0', 32)
            || $hex === str_repeat('0', 31).'1'
            || str_starts_with($hex, 'fe8')
            || str_starts_with($hex, 'fe9')
            || str_starts_with($hex, 'fea')
            || str_starts_with($hex, 'feb')
            || str_starts_with($hex, 'ff')
        ) {
            return true;
        }

        return false;
    }

    private function assertOutletExists(int $companyId, int $outletId): void
    {
        $exists = DB::table('tbl_outlets')
            ->where('id', $outletId)
            ->where('company_id', $companyId)
            ->where('del_status', 'Live')
            ->exists();

        if (! $exists) {
            throw ValidationException::withMessages(['outlet_id' => ['Outlet not found in company.']]);
        }
    }
}
