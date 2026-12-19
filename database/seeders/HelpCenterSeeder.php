<?php

namespace Database\Seeders;

use App\Models\HelpArticle;
use App\Models\HelpCategory;
use Illuminate\Database\Seeder;

class HelpCenterSeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            [
                'name'       => 'Failed or Pending Transaction',
                'slug'       => 'failed-or-pending-transaction',
                'subtitle'   => 'Money has not arrived',
                'icon'       => 'uil-exchange',
                'sort_order' => 1,
                'articles'   => [
                    [
                        'title'             => 'Why is my transfer still pending?',
                        'subtitle'          => 'Transfers',
                        'read_time_minutes' => 2,
                        'is_popular'        => true,
                        'content'           => <<<HTML
<p>A pending transfer has been received by our payment processor but has not yet been confirmed by the receiving bank. Pending does not mean the transfer has failed, and it does not mean it has been reversed.</p>
<h5>What you can do</h5>
<ol>
    <li>Check the status in your transaction history. It always shows the latest confirmed state.</li>
    <li>Confirm the account number and bank you entered.</li>
    <li>If the status has not changed after the time shown on the transaction, report the issue so we can review it.</li>
</ol>
<p>We will only tell you a transfer has failed or been reversed once our system confirms it.</p>
HTML,
                    ],
                    [
                        'title'             => 'What happens when a bank transfer fails?',
                        'subtitle'          => 'Transfers',
                        'read_time_minutes' => 3,
                        'is_popular'        => false,
                        'content'           => <<<HTML
<p>When a transfer is rejected by the receiving institution or payment rail, the funds are automatically queued for reversal back to your wallet balance.</p>
<h5>Reversal Timelines</h5>
<ul>
    <li><strong>Instant Transfers (NIP / Faster Payments):</strong> Reversed within 15 minutes to 2 hours.</li>
    <li><strong>International Wire / SEPA / ACH:</strong> Reversed within 1 to 3 business days.</li>
</ul>
HTML,
                    ],
                ],
            ],
            [
                'name'       => 'Deposits or Withdrawals',
                'slug'       => 'deposits-or-withdrawals',
                'subtitle'   => 'Missing or delayed funds',
                'icon'       => 'uil-arrow-down',
                'sort_order' => 2,
                'articles'   => [
                    [
                        'title'             => 'Why has my deposit not reflected in my wallet?',
                        'subtitle'          => 'Deposits',
                        'read_time_minutes' => 2,
                        'is_popular'        => false,
                        'content'           => <<<HTML
<p>Most bank deposits clear automatically within minutes. Delays usually occur due to interbank settlement queues or missing payment references.</p>
<h5>Checklist before contacting support</h5>
<ol>
    <li>Ensure the sender account name matches your verified profile name.</li>
    <li>Verify that you transferred to the exact virtual account number displayed on your dashboard.</li>
    <li>Wait up to 30 minutes for interbank clearing before submitting a session ID trace request.</li>
</ol>
HTML,
                    ],
                    [
                        'title'             => 'Withdrawal processing times and daily payout limits',
                        'subtitle'          => 'Withdrawals',
                        'read_time_minutes' => 3,
                        'is_popular'        => false,
                        'content'           => <<<HTML
<p>Withdrawals to local bank accounts are processed 24/7. Your daily withdrawal cap depends on your current KYC verification tier.</p>
HTML,
                    ],
                ],
            ],
            [
                'name'       => 'Card Issues',
                'slug'       => 'card-issues',
                'subtitle'   => 'Declined, blocked or lost',
                'icon'       => 'uil-credit-card',
                'sort_order' => 3,
                'articles'   => [
                    [
                        'title'             => 'Why was my virtual or physical card declined?',
                        'subtitle'          => 'Cards',
                        'read_time_minutes' => 2,
                        'is_popular'        => false,
                        'content'           => <<<HTML
<p>Card declines typically happen due to insufficient USD/local wallet balance, international merchant restrictions, or exceeding your single-transaction spending limit.</p>
<h5>How to resolve</h5>
<ol>
    <li>Check that your card is active and not frozen in the <strong>Cards</strong> tab.</li>
    <li>Confirm you have enough funds to cover both the merchant charge and cross-border FX fees.</li>
    <li>Avoid repeated failed attempts, as 3 consecutive declines may temporarily freeze the card for security.</li>
</ol>
HTML,
                    ],
                    [
                        'title'             => 'How to freeze, unfreeze, or replace a compromised card',
                        'subtitle'          => 'Cards',
                        'read_time_minutes' => 2,
                        'is_popular'        => false,
                        'content'           => <<<HTML
<p>If you notice an unrecognized charge or misplace your card, open the <strong>Cards</strong> section immediately and tap <strong>Freeze Card</strong> to block all incoming authorizations.</p>
HTML,
                    ],
                ],
            ],
            [
                'name'       => 'Account Locked',
                'slug'       => 'account-locked',
                'subtitle'   => 'Cannot access or transact',
                'icon'       => 'uil-lock-alt',
                'sort_order' => 4,
                'articles'   => [
                    [
                        'title'             => 'What to do if you suspect unauthorised access',
                        'subtitle'          => 'Security',
                        'read_time_minutes' => 2,
                        'is_popular'        => true,
                        'content'           => <<<HTML
<p>If you notice unfamiliar login alerts, password reset emails you did not request, or unrecognized transactions, lock your account immediately.</p>
<h5>Immediate Security Steps</h5>
<ol>
    <li>Change your account password and transaction PIN immediately.</li>
    <li>Freeze any active virtual or physical cards.</li>
    <li>Contact our security team via Live Chat to review recent device sessions.</li>
</ol>
<p><strong>Reminder:</strong> Never share your PIN, password, or one-time codes with anyone, including support.</p>
HTML,
                    ],
                    [
                        'title'             => 'Why is my account temporarily restricted from transacting?',
                        'subtitle'          => 'Security',
                        'read_time_minutes' => 3,
                        'is_popular'        => false,
                        'content'           => <<<HTML
<p>Accounts may be placed on a temporary compliance or security hold following multiple failed PIN attempts, login from an unrecognized device, or routine AML transaction reviews.</p>
HTML,
                    ],
                ],
            ],
            [
                'name'       => 'KYC Verification',
                'slug'       => 'kyc-verification',
                'subtitle'   => 'Documents and tier limits',
                'icon'       => 'uil-user-check',
                'sort_order' => 5,
                'articles'   => [
                    [
                        'title'             => 'How long does Verification take?',
                        'subtitle'          => 'Verification',
                        'read_time_minutes' => 2,
                        'is_popular'        => true,
                        'content'           => <<<HTML
<p>Automated identity and selfie verification typically completes within <strong>2 to 10 minutes</strong>. Manual document reviews (such as proof of address) may take up to 24 hours.</p>
<h5>Tips for instant approval</h5>
<ul>
    <li>Use a valid government-issued ID (Passport, National ID, or Driver's License).</li>
    <li>Ensure all four corners of the document are visible without glare or blur.</li>
    <li>Take your liveness selfie in a well-lit area without glasses or hats.</li>
</ul>
HTML,
                    ],
                    [
                        'title'             => 'Understanding Tier 1, Tier 2, and Tier 3 transaction limits',
                        'subtitle'          => 'Verification',
                        'read_time_minutes' => 3,
                        'is_popular'        => false,
                        'content'           => <<<HTML
<p>Upgrading your KYC tier unlocks higher single-transfer limits, higher daily cumulative outflows, and multi-currency virtual accounts.</p>
HTML,
                    ],
                ],
            ],
            [
                'name'       => 'Other Issues',
                'slug'       => 'other-issues',
                'subtitle'   => 'General questions',
                'icon'       => 'uil-ellipsis-h',
                'sort_order' => 6,
                'articles'   => [
                    [
                        'title'             => 'How to download account statements and transaction receipts',
                        'subtitle'          => 'General',
                        'read_time_minutes' => 2,
                        'is_popular'        => false,
                        'content'           => <<<HTML
<p>You can generate stamped PDF account statements or share individual transaction receipts directly from your Transaction History screen.</p>
HTML,
                    ],
                ],
            ],
        ];

        foreach ($categories as $catData) {
            $articles = $catData['articles'];
            unset($catData['articles']);

            $category = HelpCategory::updateOrCreate(
                ['slug' => $catData['slug']],
                $catData
            );

            foreach ($articles as $artData) {
                HelpArticle::updateOrCreate(
                    [
                        'help_category_id' => $category->id,
                        'title'            => $artData['title'],
                    ],
                    array_merge($artData, ['is_published' => true])
                );
            }
        }
    }
}
