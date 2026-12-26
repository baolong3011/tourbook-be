<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

final class GmailTransport extends AbstractTransport
{
    public function __construct(private readonly array $settings)
    {
        parent::__construct();
    }

    public function __toString(): string
    {
        return 'gmail_api';
    }

    protected function doSend(SentMessage $message): void
    {
        $form = ['grant_type' => 'refresh_token'];
        foreach (['client_id', 'client_secret', 'refresh_token'] as $name) {
            if (empty($this->settings[$name])) {
                throw new TransportException("Missing Gmail OAuth setting: $name");
            }
            $form[$name] = $this->settings[$name];
        }

        $stage = 'authorization';
        try {
            $auth = Http::asForm()->withoutRedirecting()->connectTimeout(4)->timeout(10)
                ->post('https://oauth2.googleapis.com/token', $form);
            $token = $auth->json('access_token');
            if (!$auth->successful() || !is_string($token) || $token === '') {
                throw new TransportException('Gmail authorization failed: HTTP '.$auth->status());
            }
            // Do not retry a send when the delivery outcome is unknown.
            $stage = 'send';
            $response = Http::withToken($token)->withoutRedirecting()->connectTimeout(4)->timeout(15)
                ->post('https://gmail.googleapis.com/gmail/v1/users/me/messages/send', [
                    'raw' => rtrim(strtr(base64_encode($message->toString()), '+/', '-_'), '='),
                ]);
            if (!$response->successful() || !$response->json('id')) {
                throw new TransportException('Gmail send failed: HTTP '.$response->status());
            }
            $message->setMessageId($response->json('id'));
        } catch (TransportException $error) {
            throw $error;
        } catch (\Throwable) {
            throw new TransportException("Gmail $stage unavailable");
        }
    }
}
