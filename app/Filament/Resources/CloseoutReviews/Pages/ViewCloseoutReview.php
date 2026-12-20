<?php

namespace App\Filament\Resources\CloseoutReviews\Pages;

use App\Filament\Resources\CloseoutReviews\CloseoutReviewResource;
use App\Models\CloseoutReview;
use App\Services\Closeout\CloseoutReviewService;
use App\Services\Expiry\ExpiryCloseoutException;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

class ViewCloseoutReview extends ViewRecord
{
    protected static string $resource = CloseoutReviewResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('completeCloseoutReview')
                ->label('Complete review')
                ->icon(Heroicon::OutlinedCheckBadge)
                ->color('success')
                ->requiresConfirmation()
                ->visible(fn (CloseoutReview $record): bool => $record->state === CloseoutReview::STATE_OPEN && (bool) Auth::user()?->can('decide_closeout_review'))
                ->action(function (CloseoutReview $record, CloseoutReviewService $reviews): void {
                    try {
                        $reviews->complete(Auth::user(), $record);

                        Notification::make()->title('Review completed')->success()->send();
                    } catch (ExpiryCloseoutException $exception) {
                        Notification::make()->title($exception->getMessage())->danger()->send();
                    }
                }),
        ];
    }
}
