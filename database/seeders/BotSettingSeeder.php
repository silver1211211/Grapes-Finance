<?php

namespace Database\Seeders;

use App\Models\BotSetting;
use Illuminate\Database\Seeder;

class BotSettingSeeder extends Seeder
{
    public function run(): void
    {
        $adminMessage = "[ 👨‍💼 Admin Msg:]\n\n" .
            "~~~~~~~~~~\n" .
            "<blockquote>Referral Program</blockquote>\n" .
            "Did you know that you can actually earn passive income simply by sharing your referral links to people? There are 2 ways to earn from sharing your referral link:\n\n" .
            "<blockquote>Referral Bonus</blockquote>\n" .
            "You will receive TRX when you share your link to your friends, on Facebook, Twitter, or any groups and channels. For each successful click on your link, you will <b>receive 0.1TRX</b> immediately.\n\n" .
            "<blockquote>Deposit Bonus</blockquote>\n" .
            "When any of your referrals make a new deposit, you will also <b>receive 20%</b> of their deposits as rewards!\n\n" .
            "<b>Your Unique Referral Link:</b>\n" .
            "👉 {referral_link}\n" .
            "Simple send /tips to see how you can start earning passive income!\n\n" .
            "~~~~~~~~~~";

        $featuredContent = "<blockquote>🌍🌍🌍 FEATURED CONTENT 🌍🌍🌍</blockquote>\n" .
            "<b>🍇 Welcome to Grape Finance</b>\n" .
            "Stake Grape, Wine, or provide liquidity to earn yield. No lock period.\n\n" .
            "<b>An ecosystem of innovative DeFi products providing real yields &amp; real opportunities, for all types of users and portfolios.</b>\n\n" .
            "How Grapes Finance works\n" .
            "The APR depends on the number of newly minted GRAPE last epoch, the price of GRAPE on the market and the TVL of the Winery which in turn is determined by the price of WINE and the number of WINE staked.\n\n" .
            "🍷 Wine Press (12 hours block)\n" .
            "🥤 Soda Press (6 hours block)\n" .
            "🍾 Seigniorage Yields (3 hours block)\n" .
            "🍇 X-Grapes Farm (1 hour block)\n\n" .
            "Learn more about 🍇 Grapes Finance now!\n\n\n" .
            "~~~~~~~~~~ 📌 ~~~~~~~~~~\n" .
            "<blockquote>  ✅ JOIN HERE:\n" .
            "@GrapesFinance_premium_v3bot\n" .
            "@GrapesFinance_premium_v3bot\n" .
            "@GrapesFinance_premium_v3bot</blockquote>";

        $welcomeMessage = "🍇Welcome to Grape Finance\n" .
            "Stake Grape, Wine, or provide liquidity to earn yield. No lock period.\n\n" .
            "An ecosystem of innovative DeFi products providing real yields & real opportunities, for all types of users and portfolios.\n\n" .
            "  How Grapes Finance works\n" .
            "The APR depends on the number of newly minted GRAPE last epoch, the price of GRAPE on the market and the TVL of the Winery which in turn is determined by the price of WINE and the number of WINE staked.\n\n" .
            "  🍷 Wine Press (12 hours block)\n" .
            "🥤 Soda Press (6 hours block)\n" .
            "🍾 Seigniorage Yields (3 hours block)\n" .
            "🍇 X-Grapes Farm (1 hour block)\n\n" .
            "Press /tips to learn more about our investment tips.";

        $settings = [
            // General
            ['key' => 'welcome_image_url', 'value' => 'https://i.ibb.co/21LWgchM/photo-2025-04-23-13-43-54.jpg', 'type' => 'string', 'group' => 'general'],
            ['key' => 'welcome_message',   'value' => $welcomeMessage, 'type' => 'text', 'group' => 'general'],

            // Messages
            ['key' => 'admin_message',    'value' => $adminMessage,    'type' => 'text', 'group' => 'messages'],
            ['key' => 'featured_content', 'value' => $featuredContent, 'type' => 'text', 'group' => 'messages'],

            // Referral
            ['key' => 'referral_level_1_percent',       'value' => '5',      'type' => 'decimal', 'group' => 'referral'],
            ['key' => 'referral_level_2_percent',       'value' => '3',      'type' => 'decimal', 'group' => 'referral'],
            ['key' => 'referral_level_3_percent',       'value' => '2',      'type' => 'decimal', 'group' => 'referral'],
            ['key' => 'referral_level_4_percent',       'value' => '1',      'type' => 'decimal', 'group' => 'referral'],
            ['key' => 'referral_status',                'value' => 'active', 'type' => 'string',  'group' => 'referral'],
            ['key' => 'referral_commission_on_deposit', 'value' => 'yes',    'type' => 'string',  'group' => 'referral'],
        ];

        foreach ($settings as $setting) {
            BotSetting::updateOrCreate(
                ['key' => $setting['key']],
                $setting
            );
        }
    }
}
