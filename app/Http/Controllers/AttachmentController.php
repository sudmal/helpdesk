<?php

namespace App\Http\Controllers;

use App\Models\TicketAttachment;
use App\Models\User;
use App\Services\TicketService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;

class AttachmentController extends Controller
{
    public function __construct(private TicketService $ticketService) {}

    /** Загрузка вложения (вызывается AJAX из компонента AttachmentUpload) */
    public function store(Request $request)
    {
        $request->validate([
            'file'       => ['required', 'file', 'max:102400', // 100MB
                'mimes:jpg,jpeg,png,gif,webp,mp4,mov,avi,mp3,ogg,wav,m4a,pdf,doc,docx,xls,xlsx'],
            'ticket_id'  => 'required|exists:tickets,id',
            'context'    => 'nullable|in:attachment,close,comment',
            'comment_id' => 'nullable|exists:ticket_comments,id',
        ]);

        $ticket = \App\Models\Ticket::findOrFail($request->ticket_id);
        $this->authorize('comment', $ticket);

        if ($request->filled('comment_id')) {
            $ticket->comments()->findOrFail($request->comment_id);
        }

        $attachment = $this->ticketService->storeAttachment(
            $ticket,
            $request->file('file'),
            auth()->user(),
            $request->context ?? 'attachment',
            $request->comment_id
        );

        return response()->json([
            'id'            => $attachment->id,
            'original_name' => $attachment->original_name,
            'url'           => $attachment->url,
            'mime_type'     => $attachment->mime_type,
            'size'          => $attachment->size,
            'is_image'      => $attachment->isImage(),
            'is_video'      => $attachment->isVideo(),
            'is_audio'      => $attachment->isAudio(),
        ]);
    }

    /** Скачивание файла */
    public function download(int $id)
    {
        $attachment = TicketAttachment::findOrFail($id);
        abort_unless($attachment->ticket, 404);
        $this->authorize('view', $attachment->ticket);

        return $this->fileResponse($attachment, ResponseHeaderBag::DISPOSITION_ATTACHMENT);
    }

    public function content(TicketAttachment $attachment)
    {
        abort_unless($attachment->ticket, 404);
        $this->authorize('view', $attachment->ticket);

        return $this->fileResponse($attachment, ResponseHeaderBag::DISPOSITION_INLINE);
    }

    public function mobileContent(Request $request, TicketAttachment $attachment)
    {
        abort_unless($attachment->ticket, 404);
        $viewer = User::whereKey($request->query('viewer'))->where('is_active', true)->first();
        abort_unless($viewer && Gate::forUser($viewer)->allows('view', $attachment->ticket), 403);

        return $this->fileResponse($attachment, ResponseHeaderBag::DISPOSITION_INLINE);
    }

    private function fileResponse(TicketAttachment $attachment, string $disposition)
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($attachment->stored_path), 404);
        $response = response()->file($disk->path($attachment->stored_path), [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'no-referrer',
        ]);
        $contentType = $response->getFile()->getMimeType();
        if (!in_array($contentType, TicketAttachment::ALLOWED_MIMES, true)) {
            $disposition = ResponseHeaderBag::DISPOSITION_ATTACHMENT;
            $contentType = 'application/octet-stream';
        }
        $response->headers->set('Content-Type', $contentType);
        $response->setContentDisposition($disposition, $attachment->original_name);

        return $response;
    }

    /** Удаление вложения */
    public function destroy(int $id)
    {
        $attachment = TicketAttachment::findOrFail($id);
        $this->authorize('update', $attachment->ticket);

        Storage::disk('local')->delete($attachment->stored_path);
        $attachment->delete();

        return response()->json(['ok' => true]);
    }
}
