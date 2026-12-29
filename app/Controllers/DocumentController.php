<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Session;
use App\Models\Document;
use App\Services\DocumentService;
use Throwable;

final class DocumentController extends Controller
{
    public function download(string $id): void
    {
        $this->send((int) $id, 'attachment');
    }

    public function preview(string $id): void
    {
        $this->send((int) $id, 'inline');
    }

    private function send(int $id, string $disposition): never
    {
        $user = Auth::user();
        $doc = Document::find($id);
        if ($doc === null || !DocumentService::canView($doc, $user)) {
            abort(404);
        }
        try {
            $data = (new DocumentService())->contents($doc);
        } catch (Throwable $e) {
            error_log('[documents] download #' . $id . ': ' . $e->getMessage());
            Session::flash('error', 'เปิดเอกสารไม่ได้ในขณะนี้ กรุณาลองใหม่ภายหลัง');
            redirect('/dashboard');
        }
        Document::log($id, $user->id, $disposition === 'inline' ? 'previewed' : 'downloaded');

        // Only MIME types verified at upload time (PDF/JPG/PNG) are ever stored.
        $ext = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'][$doc['mime_type']] ?? 'bin';
        header('Content-Type: ' . $doc['mime_type']);
        header('Content-Length: ' . strlen($data));
        header("Content-Disposition: {$disposition}; filename=\"document-{$id}.{$ext}\"; filename*=UTF-8''" . rawurlencode((string) $doc['original_name']));
        header('X-Content-Type-Options: nosniff');
        echo $data;
        exit;
    }
}
