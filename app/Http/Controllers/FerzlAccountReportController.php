<?php

namespace App\Http\Controllers;

use App\Models\FerzlAccountReport;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

class FerzlAccountReportController extends Controller
{
    /**
     * Return the current organization's report and tell the client whether
     * it should show the FERZL prompt.
     */
    public function status(Request $request)
    {
        $user = $request->user();

        if ($this->isTfomsUser($user)) {
            return response()->json([
                'scope' => 'tfoms',
                'needs_prompt' => false,
                'report' => null,
            ]);
        }

        if (!$this->isMedicalOrganizationUser($user)) {
            return response()->json([
                'scope' => 'none',
                'needs_prompt' => false,
                'report' => null,
            ]);
        }

        $report = FerzlAccountReport::where('organization_id', $user->organization_id)->first();

        return response()->json([
            'scope' => 'medical_organization',
            'needs_prompt' => !$report || !$report->is_received || is_null($report->has_access),
            'report' => $this->reportPayload($report),
        ]);
    }

    /**
     * Store a report for the medical organization of the authenticated user.
     */
    public function store(Request $request)
    {
        $user = $request->user();

        if (!$this->isMedicalOrganizationUser($user)) {
            return response()->json([
                'message' => 'Сведения могут отправлять только сотрудники медицинских организаций.',
            ], 403);
        }

        $validator = Validator::make($request->all(), [
            'is_received' => 'required|boolean',
            'not_received_reason' => 'nullable|string|max:2000',
            'received_at' => 'nullable|date|before_or_equal:today',
            'has_access' => 'required|boolean',
            'responsible_phone' => 'required|string|max:64',
            'note' => 'nullable|string|max:2000',
        ]);

        $validator->after(function ($validator) use ($request) {
            if ($request->boolean('is_received') && !$request->filled('received_at')) {
                $validator->errors()->add(
                    'received_at',
                    'Укажите дату получения учетной записи.'
                );
            }

            if (!$request->boolean('is_received') && !$request->filled('not_received_reason')) {
                $validator->errors()->add(
                    'not_received_reason',
                    'Укажите причину, по которой учетная запись не получена.'
                );
            }
        });

        if ($validator->fails()) {
            return response()->json([
                'message' => 'Проверьте заполнение формы.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $validated = $validator->validated();
        $isReceived = (bool) $validated['is_received'];

        $report = FerzlAccountReport::updateOrCreate(
            ['organization_id' => $user->organization_id],
            [
                'is_received' => $isReceived,
                'not_received_reason' => $isReceived
                    ? null
                    : trim($validated['not_received_reason']),
                'received_at' => $isReceived ? $validated['received_at'] : null,
                'has_access' => (bool) $validated['has_access'],
                'responsible_phone' => trim($validated['responsible_phone']),
                'note' => isset($validated['note']) ? trim($validated['note']) : null,
                'reported_by_user_id' => $user->id,
            ]
        );

        return response()->json([
            'message' => 'Сведения сохранены.',
            'report' => $this->reportPayload($report),
        ]);
    }

    /**
     * Return a row for every medical institution, including those which have
     * not submitted FERZL information yet.
     */
    public function summary(Request $request)
    {
        if (!$this->isTfomsUser($request->user())) {
            return response()->json([
                'message' => 'Сводная таблица доступна только сотрудникам ТФОМС.',
            ], 403);
        }

        $medicalOrganizations = Organization::query()
            ->select(['id', 'name', 'short_name'])
            ->whereHas('type', function ($query) {
                $query->where('name', 'mo');
            })
            ->orderBy('name')
            ->get();

        $organizationIds = $medicalOrganizations->pluck('id');

        $reports = FerzlAccountReport::with('reportedBy')
            ->whereIn('organization_id', $organizationIds)
            ->get()
            ->keyBy('organization_id');

        $rows = $medicalOrganizations->map(function ($organization) use ($reports) {
            $report = $reports->get($organization->id);

            return [
                'id' => $organization->id,
                'organization_id' => $organization->id,
                'organization_name' => $organization->name,
                'organization_short_name' => $organization->short_name,
                'is_received' => $report ? $report->is_received : null,
                'not_received_reason' => $report ? $report->not_received_reason : null,
                'received_at' => $report && $report->received_at
                    ? $report->received_at->format('Y-m-d')
                    : null,
                'has_access' => $report ? $report->has_access : null,
                'responsible_phone' => $report ? $report->responsible_phone : null,
                'note' => $report ? $report->note : null,
                'reported_by' => $report
                    ? $this->userFullName($report->reportedBy)
                    : null,
                'updated_at' => $report && $report->updated_at
                    ? $report->updated_at->toIso8601String()
                    : null,
            ];
        })->values();

        return response()->json(['data' => $rows]);
    }

    private function reportPayload(?FerzlAccountReport $report)
    {
        if (!$report) {
            return null;
        }

        return [
            'is_received' => $report->is_received,
            'not_received_reason' => $report->not_received_reason,
            'received_at' => $report->received_at
                ? $report->received_at->format('Y-m-d')
                : null,
            'has_access' => $report->has_access,
            'responsible_phone' => $report->responsible_phone,
            'note' => $report->note,
            'updated_at' => $report->updated_at
                ? $report->updated_at->toIso8601String()
                : null,
        ];
    }

    private function isMedicalOrganizationUser(User $user)
    {
        return $user->hasRole('mo') || $this->organizationType($user) === 'mo';
    }

    private function isTfomsUser(User $user)
    {
        return $user->hasRole('tfoms') || $this->organizationType($user) === 'tfoms';
    }

    private function organizationType(User $user)
    {
        $user->loadMissing('organization.type');

        if (!$user->organization || !$user->organization->type) {
            return null;
        }

        return mb_strtolower(trim($user->organization->type->name));
    }

    private function userFullName(?User $user)
    {
        if (!$user) {
            return null;
        }

        return trim(implode(' ', array_filter([
            $user->last_name,
            $user->first_name,
            $user->middle_name,
        ])));
    }
}
