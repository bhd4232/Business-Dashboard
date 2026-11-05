<?php

namespace App\Services\SupportChat;

use App\Models\Company;
use App\Services\CompanySettingsService;
use App\Support\PhoneLinks;

/**
 * Support chat settings, one block per surface, kept in the company's own
 * settings JSON (`support_chat.<surface>`) so one company's numbers and
 * answers can never be read for another company or another surface.
 */
class SupportChatSettingsService
{
    public const DEFAULTS = [
        // Off until the owner switches a surface on.
        'enabled' => false,
        'greeting' => '',
        'phone' => '',
        'whatsapp' => '',
        'hours' => '',
        // Use the company's AI when it is on and live; off = saved answers and the guide only.
        'ai_enabled' => true,
        // Push alert to staff when someone asks for a person.
        'alert_staff' => true,
        // [['keywords' => 'a, b', 'answer' => '...'], ...] -- extra saved answers for THIS surface only.
        'answers' => [],
    ];

    public const MAX_ANSWERS = 50;

    public function all(Company $company, string $surface): array
    {
        $stored = (array) data_get((array) $company->settings, "support_chat.{$surface}", []);
        $settings = array_merge(self::DEFAULTS, array_intersect_key($stored, self::DEFAULTS));
        $settings['enabled'] = (bool) $settings['enabled'];
        $settings['ai_enabled'] = (bool) $settings['ai_enabled'];
        $settings['alert_staff'] = (bool) $settings['alert_staff'];
        $settings['answers'] = $this->cleanAnswers((array) $settings['answers']);

        return $settings;
    }

    public function enabled(Company $company, string $surface): bool
    {
        return SupportSurface::isValid($surface) && $this->all($company, $surface)['enabled'];
    }

    public function save(Company $company, string $surface, array $data): void
    {
        abort_unless(SupportSurface::isValid($surface), 404);

        $existing = $this->all($company, $surface);
        $settings = (array) $company->settings;
        $settings['support_chat'][$surface] = [
            'enabled' => (bool) ($data['enabled'] ?? $existing['enabled']),
            'greeting' => mb_substr(trim((string) ($data['greeting'] ?? $existing['greeting'])), 0, 300),
            'phone' => mb_substr(trim((string) ($data['phone'] ?? $existing['phone'])), 0, 30),
            'whatsapp' => mb_substr(trim((string) ($data['whatsapp'] ?? $existing['whatsapp'])), 0, 30),
            'hours' => mb_substr(trim((string) ($data['hours'] ?? $existing['hours'])), 0, 200),
            'ai_enabled' => (bool) ($data['ai_enabled'] ?? $existing['ai_enabled']),
            'alert_staff' => (bool) ($data['alert_staff'] ?? $existing['alert_staff']),
            'answers' => $this->cleanAnswers((array) ($data['answers'] ?? $existing['answers'])),
        ];

        $company->forceFill(['settings' => $settings])->save();
    }

    /**
     * The phone and WhatsApp number to give a person who asks for a human.
     * This surface's own numbers first, then the company's hotline / WhatsApp
     * from Company Settings; nothing from any other surface.
     *
     * @return array{phone:string,whatsapp:string,phone_url:?string,whatsapp_url:?string,hours:string}
     */
    public function contact(Company $company, string $surface): array
    {
        $settings = $this->all($company, $surface);
        $invoice = app(CompanySettingsService::class)->invoice($company);

        $phone = $this->firstFilled($settings['phone'], $invoice['support_hotline'] ?? '', $invoice['hotline'] ?? '', (string) $company->phone);
        $whatsapp = $this->firstFilled($settings['whatsapp'], $invoice['whatsapp'] ?? '');

        return [
            'phone' => $phone,
            'whatsapp' => $whatsapp,
            'phone_url' => PhoneLinks::telUrl($phone),
            'whatsapp_url' => PhoneLinks::whatsappUrl($whatsapp),
            'hours' => $settings['hours'],
        ];
    }

    /** @return list<array{keywords:string,answer:string}> */
    protected function cleanAnswers(array $answers): array
    {
        $clean = [];
        foreach ($answers as $row) {
            $keywords = trim((string) ($row['keywords'] ?? ''));
            $answer = trim((string) ($row['answer'] ?? ''));
            if ($keywords === '' || $answer === '') {
                continue;
            }
            $clean[] = ['keywords' => mb_substr($keywords, 0, 200), 'answer' => mb_substr($answer, 0, 1000)];
            if (count($clean) >= self::MAX_ANSWERS) {
                break;
            }
        }

        return $clean;
    }

    protected function firstFilled(string ...$values): string
    {
        foreach ($values as $value) {
            if (trim($value) !== '') {
                return trim($value);
            }
        }

        return '';
    }
}
