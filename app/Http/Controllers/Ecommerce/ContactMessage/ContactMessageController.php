<?php

declare(strict_types=1);

namespace App\Http\Controllers\Ecommerce\ContactMessage;

use App\Enums\ContactMessageStatusEnum;
use App\Http\Controllers\Controller;
use App\Models\Ecommerce\ContactMessage\ContactMessage;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ContactMessageController extends Controller
{
    public function index(Request $request): LengthAwarePaginator
    {
        return ContactMessage::query()
            ->when($request->search, function ($query, string $search): void {
                $query->where(function ($q) use ($search): void {
                    $q->where('name', 'like', "%{$search}%")
                        ->orWhere('phone', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%")
                        ->orWhere('subject', 'like', "%{$search}%");
                });
            })
            ->when(
                ContactMessageStatusEnum::tryFrom((string) $request->status),
                fn ($query, ContactMessageStatusEnum $status) => $query->where('status', $status->value)
            )
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 10))
            ->through(fn (ContactMessage $contactMessage): array => [
                'id' => $contactMessage->id,
                'name' => $contactMessage->name,
                'phone' => $contactMessage->phone,
                'email' => $contactMessage->email,
                'subject' => $contactMessage->subject,
                'excerpt' => Str::limit((string) $contactMessage->message, 80),
                'status' => $contactMessage->status->value,
                'status_label' => $contactMessage->status->name,
                'created_at' => $contactMessage->created_at?->format('d M Y, h:i A'),
            ]);
    }

    /**
     * Opening a message marks it read, as an inbox does.
     *
     * @return array<string, mixed>
     */
    public function show(ContactMessage $contactMessage): array
    {
        if ($contactMessage->status === ContactMessageStatusEnum::New) {
            $contactMessage->update(['status' => ContactMessageStatusEnum::Read]);
        }

        return [
            'id' => $contactMessage->id,
            'name' => $contactMessage->name,
            'phone' => $contactMessage->phone,
            'email' => $contactMessage->email,
            'subject' => $contactMessage->subject,
            'message' => $contactMessage->message,
            'status' => $contactMessage->status->value,
            'status_label' => $contactMessage->status->name,
            'created_at' => $contactMessage->created_at?->format('d M Y, h:i A'),
        ];
    }

    public function update(Request $request, ContactMessage $contactMessage): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::enum(ContactMessageStatusEnum::class)],
        ]);

        $contactMessage->update(['status' => $validated['status']]);

        return successResponse('Message status updated successfully');
    }

    public function destroy(ContactMessage $contactMessage): JsonResponse
    {
        $contactMessage->delete();

        return successResponse('Message deleted successfully');
    }
}
