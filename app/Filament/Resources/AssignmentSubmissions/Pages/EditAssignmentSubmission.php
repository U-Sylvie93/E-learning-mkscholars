<?php

namespace App\Filament\Resources\AssignmentSubmissions\Pages;

use App\Filament\Resources\AssignmentSubmissions\AssignmentSubmissionResource;
use App\Models\AssignmentSubmission;
use App\Services\AssignmentGradingService;
use Filament\Resources\Pages\EditRecord;

class EditAssignmentSubmission extends EditRecord
{
    protected static string $resource = AssignmentSubmissionResource::class;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (($data['status'] ?? null) === AssignmentSubmission::STATUS_GRADED) {
            $data['graded_at'] = now();
        }

        return $data;
    }

    protected function afterSave(): void
    {
        app(AssignmentGradingService::class)->notifyIfNewlyGraded($this->record);
    }
}
