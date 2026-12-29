<?php

namespace Tests\Feature\Ims;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\AssertsInfoTips;
use Tests\TestCase;

/**
 * Phase 3 of docs/info-icon-instructions-plan.md: the instruction texts of the
 * IMS Office and the Investor portal live in an ⓘ icon, not in a grey line.
 */
class ImsInfoTipTest extends TestCase
{
    use AssertsInfoTips;
    use ImsTestHelpers;
    use RefreshDatabase;

    public function test_the_office_settings_texts_sit_in_an_information_icon(): void
    {
        $this->imsCompany();
        $this->actingAs($this->staff());

        $html = $this->get($this->imsUrl('office/ims-settings'))->assertOk()->getContent();

        foreach ([
            'A Super Admin changes the domain in the ERP: Settings → Delivery, resellers, investors → IMS domain settings.',
            'Every piece of news is always shown in the investor portal. Choose which also go by SMS and by e-mail. E-mail reaches only investors who have an e-mail address.',
            'Off: invites cannot be used. Investors added by the office are not affected.',
        ] as $text) {
            $this->assertTextIsInInfoTip($html, $text);
        }
    }

    public function test_the_investor_portal_texts_sit_in_an_information_icon(): void
    {
        $this->imsCompany();
        $investor = $this->verified($this->newInvestor());
        $this->actingAs($this->portalAccount($investor), 'investor');

        $profile = $this->get($this->imsUrl('investor/profile'))->assertOk()->getContent();
        $this->assertTextIsInInfoTip($profile, 'To change any of these, please contact the company office.');

        $nominees = $this->get($this->imsUrl('investor/nominees'))->assertOk()->getContent();
        $this->assertTextIsInInfoTip($nominees, 'The people who receive your money if something happens to you. With more than one, their shares must add up to 100%.');

        $statement = $this->get($this->imsUrl('investor/statement'))->assertOk()->getContent();
        $this->assertTextIsInInfoTip($statement, 'Profit and loss appear once the company confirms a project\'s settlement. A reinvested amount moves into a new investment, which is listed as its own entry.');
    }
}
