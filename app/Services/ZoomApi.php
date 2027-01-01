<?php

declare(strict_types=1);

namespace App\Services;

use GuzzleHttp\Client;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use RuntimeException;

/** Zoom REST API with a Server-to-Server OAuth app. Exceptions carry a Thai message for officers, never a secret. */
final class ZoomApi
{
    public function __construct(private readonly ClientInterface $http = new Client(['timeout' => 15, 'connect_timeout' => 5, 'allow_redirects' => false, 'http_errors' => false]))
    {
    }

    /** Switched on and completely configured. */
    public static function ready(): bool
    {
        return config('zoom.enabled') && config('zoom.account_id') !== '' && config('zoom.client_id') !== '' && config('zoom.client_secret') !== '';
    }

    public function token(): string
    {
        $data = $this->request('POST', config('zoom.oauth_url') . '/oauth/token', [
            'auth'        => [config('zoom.client_id'), config('zoom.client_secret')],
            'form_params' => ['grant_type' => 'account_credentials', 'account_id' => config('zoom.account_id')],
        ]);
        return is_string($data['access_token'] ?? null) ? $data['access_token'] : throw new RuntimeException('Zoom ไม่ส่งโทเค็นกลับมา');
    }

    /**
     * The answer also holds start_url, which signs anyone in as the host: it is dropped here on purpose.
     * @param array<string, mixed> $booking
     * @return array{url: string, id: string, passcode: ?string}
     */
    public function create(array $booking): array
    {
        $waiting = (bool) config('zoom.waiting_room');
        $data = $this->request('POST', config('zoom.api_url') . '/users/' . rawurlencode((string) $booking['host_email']) . '/meetings', [
            'headers' => ['Authorization' => 'Bearer ' . $this->token()],
            'json'    => [
                'topic'      => $booking['topic'],
                'type'       => 2,
                'start_time' => "{$booking['date']}T{$booking['start']}:00",
                'timezone'   => config('app.timezone'),
                'duration'   => (int) ((strtotime($booking['end']) - strtotime($booking['start'])) / 60),
                'password'   => (string) random_int(100000, 999999),
                'settings'   => ['waiting_room' => $waiting, 'join_before_host' => !$waiting],
            ],
        ]);
        if (!isset($data['id']) || !is_string($data['join_url'] ?? null)) {
            throw new RuntimeException('Zoom ไม่ส่งลิงก์กลับมา ตรวจในบัญชี Zoom ก่อนลองอีกครั้ง');
        }
        return ['url' => $data['join_url'], 'id' => (string) $data['id'], 'passcode' => isset($data['password']) ? (string) $data['password'] : null];
    }

    public function delete(string $meetingId): void
    {
        $this->request('DELETE', config('zoom.api_url') . '/meetings/' . rawurlencode($meetingId), ['headers' => ['Authorization' => 'Bearer ' . $this->token()]], [404]);
    }

    /** The host key belongs to the Zoom user, not to one meeting: the old key stops working. */
    public function setHostKey(string $hostEmail, string $key): void
    {
        try {
            $this->request('PATCH', config('zoom.api_url') . '/users/' . rawurlencode($hostEmail), ['headers' => ['Authorization' => 'Bearer ' . $this->token()], 'json' => ['host_key' => $key]]);
        } catch (RuntimeException $e) {
            throw str_contains($e->getMessage(), 'already started') ? new ZoomMeetingRunning('บัญชี Zoom นี้กำลังประชุมอยู่ เปลี่ยน Host Key ไม่ได้จนกว่าจะจบการประชุม') : $e;
        }
    }

    /** @param array<string, mixed> $options @param int[] $accept @return array<string, mixed> */
    private function request(string $method, string $url, array $options, array $accept = []): array
    {
        try {
            $response = $this->http->request($method, $url, $options);
        } catch (GuzzleException $e) {
            error_log('[zoom] ' . $method . ' ' . $e::class);
            throw new RuntimeException('ไม่ได้รับคำตอบจาก Zoom ตรวจในบัญชี Zoom ก่อนลองอีกครั้ง');
        }
        $status = $response->getStatusCode();
        $data = json_decode((string) $response->getBody(), true);
        $data = is_array($data) ? $data : [];
        if (($status < 200 || $status >= 300) && !in_array($status, $accept, true)) {
            $detail = mb_substr((string) ($data['message'] ?? $data['reason'] ?? $data['error'] ?? ''), 0, 200);
            error_log("[zoom] {$method} HTTP {$status} {$detail}");
            throw new RuntimeException(trim("Zoom ตอบว่าไม่สำเร็จ (HTTP {$status}) {$detail}"));
        }
        return $data;
    }
}
