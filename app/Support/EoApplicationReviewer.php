<?php

namespace App\Support;

use App\Http\Middleware\HandleInertiaRequests;
use App\Mail\EoApplicationStatusMail;
use App\Models\EoApplication;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class EoApplicationReviewer
{
    /**
     * Setujui pengajuan EO, naikkan role pemohon menjadi EO, kirim notifikasi & email, serta catat audit log.
     */
    public static function approve(User $admin, string $applicationId): void
    {
        DB::transaction(function () use ($admin, $applicationId): void {
            $application = EoApplication::where('id', $applicationId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($application->status !== 'PENDING') {
                throw ValidationException::withMessages([
                    'application' => 'Pengajuan EO ini sudah pernah ditinjau sebelumnya.',
                ]);
            }

            $application->forceFill([
                'status' => 'APPROVED',
                'rejection_reason' => null,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ])->save();

            $applicant = User::where('id', $application->user_id)
                ->lockForUpdate()
                ->firstOrFail();

            $applicant->forceFill([
                'role' => 'EO',
                'phone' => $applicant->phone ?: $application->contact_phone,
            ])->save();

            DB::table('notifications')->insert([
                'id' => Str::uuid()->toString(),
                'user_id' => $applicant->id,
                'type' => 'EO_APPLICATION_UPDATED',
                'title' => 'Pengajuan Event Organizer Disetujui!',
                'message' => "Selamat! Pengajuan organisasi \"{$application->organization_name}\" telah disetujui oleh Administrator. Akun Anda kini resmi berstatus Event Organizer.",
                'action_url' => '/eo/dashboard',
                'created_at' => now(),
            ]);

            Mail::to($applicant->email)->send(
                (new EoApplicationStatusMail(
                    applicantName: $applicant->name,
                    organizationName: $application->organization_name,
                    approved: true,
                ))->afterCommit()
            );
        });

        Cache::forget(HandleInertiaRequests::ADMIN_COUNTS_CACHE_KEY);

        AuditLog::record(
            action: 'eo_application.reviewed',
            actorId: $admin->id,
            subjectType: 'eo_application',
            subjectId: $applicationId,
            metadata: ['decision' => 'APPROVED'],
        );
    }

    /**
     * Tolak pengajuan EO beserta alasan penolakan, kirim notifikasi & email, serta catat audit log.
     */
    public static function reject(
        User $admin,
        string $applicationId,
        string $rejectionReason,
        string $actionUrl = '/dashboard#pengajuan-eo',
    ): void {
        DB::transaction(function () use ($admin, $applicationId, $rejectionReason, $actionUrl): void {
            $application = EoApplication::where('id', $applicationId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($application->status !== 'PENDING') {
                throw ValidationException::withMessages([
                    'rejection_reason' => 'Pengajuan EO ini sudah pernah ditinjau sebelumnya.',
                ]);
            }

            $application->forceFill([
                'status' => 'REJECTED',
                'rejection_reason' => $rejectionReason,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ])->save();

            DB::table('notifications')->insert([
                'id' => Str::uuid()->toString(),
                'user_id' => $application->user_id,
                'type' => 'EO_APPLICATION_UPDATED',
                'title' => 'Pengajuan Event Organizer Belum Disetujui',
                'message' => "Pengajuan organisasi \"{$application->organization_name}\" belum dapat disetujui. Catatan evaluasi: {$rejectionReason}",
                'action_url' => $actionUrl,
                'created_at' => now(),
            ]);

            $applicant = User::find($application->user_id);
            if ($applicant) {
                Mail::to($applicant->email)->send(
                    (new EoApplicationStatusMail(
                        applicantName: $applicant->name,
                        organizationName: $application->organization_name,
                        approved: false,
                        rejectionReason: $rejectionReason,
                    ))->afterCommit()
                );
            }
        });

        Cache::forget(HandleInertiaRequests::ADMIN_COUNTS_CACHE_KEY);

        AuditLog::record(
            action: 'eo_application.reviewed',
            actorId: $admin->id,
            subjectType: 'eo_application',
            subjectId: $applicationId,
            metadata: ['decision' => 'REJECTED'],
        );
    }
}
