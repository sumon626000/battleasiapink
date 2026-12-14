<?php

namespace Database\Seeders;

use App\Models\HelpArticle;
use App\Models\HelpCategory;
use Illuminate\Database\Seeder;

/**
 * Module 18 / 07 — initial help center content (REAL content, not demo): the live landing FAQ (EN + BN) and the
 * player support FAQ, grouped into categories matching the ticket categories. Idempotent: only creates missing
 * slugs, never overwrites articles an admin has edited.
 *
 *   php artisan db:seed --class=M18HelpCenterSeeder
 */
class M18HelpCenterSeeder extends Seeder
{
    public function run(): void
    {
        $cats = [
            ['getting-started', 'Getting started', 'Accounts, sign-in and eligibility', 'account', 'account', ['bn' => ['title' => 'শুরু করা', 'description' => 'অ্যাকাউন্ট, সাইন-ইন ও যোগ্যতা']]],
            ['tournaments', 'Tournaments & rooms', 'Joining matches, room IDs, results and disputes', 'tournament', 'tournament', ['bn' => ['title' => 'টুর্নামেন্ট ও রুম', 'description' => 'ম্যাচে যোগ, রুম ID, রেজাল্ট ও ডিসপিউট']]],
            ['wallet-payments', 'Wallet & payments', 'BAC deposits, withdrawals, prizes and refunds', 'wallet', 'wallet', ['bn' => ['title' => 'ওয়ালেট ও পেমেন্ট', 'description' => 'BAC ডিপোজিট, উইথড্র, পুরস্কার ও রিফান্ড']]],
            ['fair-play', 'Fair play & safety', 'Anti-cheat rules and reporting players', 'fairplay', 'tournament', ['bn' => ['title' => 'ফেয়ার প্লে ও নিরাপত্তা', 'description' => 'অ্যান্টি-চিট নিয়ম ও রিপোর্ট']]],
            ['shop-orders', 'Shop & orders', 'BAC shop purchases and order problems', 'shop', 'shop', ['bn' => ['title' => 'শপ ও অর্ডার', 'description' => 'BAC শপ কেনাকাটা ও অর্ডারের সমস্যা']]],
            ['referral-rewards', 'Referral & rewards', 'Referral codes, missions and rewards', 'referral', 'referral', ['bn' => ['title' => 'রেফারেল ও রিওয়ার্ড', 'description' => 'রেফারেল কোড, মিশন ও রিওয়ার্ড']]],
            ['support-help', 'Using support', 'Tickets, response times, disputes and appeals', 'help', 'technical', ['bn' => ['title' => 'সাপোর্ট ব্যবহার', 'description' => 'টিকেট, রেসপন্স সময়, ডিসপিউট ও আপিল']]],
        ];
        $ids = [];
        foreach ($cats as $i => [$slug, $title, $desc, $icon, $sc, $tr]) {
            $c = HelpCategory::firstOrCreate(['slug' => $slug], ['title' => $title, 'description' => $desc, 'icon' => $icon,
                'support_category' => $sc, 'translations' => $tr, 'sort' => $i * 10, 'is_active' => true]);
            $ids[$slug] = $c->id;
        }

        $articles = [
            // [slug, category, title, body, bn title, bn body, featured, tags]
            ['how-tournaments-stay-fair', 'fair-play', 'How do you keep tournaments fair?',
                'Every room is monitored and match results are reviewed. Cheating, teaming, emulator abuse, or exploits can lead to disqualification and account action.',
                'টুর্নামেন্ট কীভাবে ফেয়ার রাখেন?', 'প্রতিটি রুম মনিটর করা হয় এবং রেজাল্ট রিভিউ হয়। চিট, টিমিং, এমুলেটর বা এক্সপ্লয়েটে ডিসকোয়ালিফাই ও অ্যাকাউন্ট অ্যাকশন হতে পারে।', false, 'cheat,fair play,ban'],
            ['report-a-cheater', 'fair-play', 'What happens if I suspect a cheater?',
                "Open a support ticket in the Tournament category with the match name, player ID, and screenshots or video. Staff review reports after each event.\n\nIf the cheating changed your result, open a dispute on that match instead so a reviewer can correct it.",
                'চিটার সন্দেহ হলে কী করব?', 'Tournament ক্যাটাগরিতে টিকেট খুলুন — ম্যাচ নাম, প্লেয়ার ID ও স্ক্রিনশট/ভিডিও দিন। ইভেন্টের পর স্টাফ রিভিউ করে।', false, 'report,cheater,evidence'],
            ['room-id-and-password', 'tournaments', 'When do I receive my Room ID and password?',
                'Room credentials appear on your match page shortly before the scheduled start. Join early and follow in-room instructions. You also get a "room is ready" notification.',
                'রুম ID ও পাসওয়ার্ড কখন পাব?', 'শিডিউল শুরুর আগে ম্যাচ পেজে credentials দেখা যায়। সময়মতো জয়েন করুন।', true, 'room,password,match'],
            ['how-prizes-are-awarded', 'wallet-payments', 'How are prizes awarded?',
                'After staff confirm results, BAC is credited to winners’ wallets. You can use BAC for the next match, the shop, or withdraw on shop.battleasia.gg after review.',
                'পুরস্কার কীভাবে পাব?', 'স্টাফ রেজাল্ট কনফার্ম করলে বিজয়ীর ওয়ালেটে BAC যোগ হয়। পরের ম্যাচ, শপ, বা shop.battleasia.gg থেকে withdraw (রিভিউর পর)।', true, 'prize,winnings,bac'],
            ['payment-methods', 'wallet-payments', 'Which payment methods are supported?',
                'Deposits use bKash, Nagad, or USDT (and channels your admin enables). Upload proof in the BAC shop; staff approve before your balance updates.',
                'কোন পেমেন্ট মেথড?', 'bKash, Nagad, USDT (এবং admin-এ চালু চ্যানেল)। BAC shop-এ proof আপলোড; স্টাফ approve করার পর ব্যালেন্স।', false, 'bkash,nagad,usdt,deposit'],
            ['how-withdrawals-work', 'wallet-payments', 'How do withdrawals work?',
                'Sign in on shop.battleasia.gg, open Withdraw, and request a payout to bKash/Nagad or crypto. Requests go through a short security review and usually land within a few minutes to hours.',
                'উইথড্র কীভাবে?', 'shop.battleasia.gg-এ সাইন ইন → Withdraw → bKash/Nagad/crypto payout। রিকোয়েস্ট রিভিউ হয়।', true, 'withdraw,payout'],
            ['deposit-not-credited', 'wallet-payments', 'My deposit is not credited yet',
                "Deposits are approved by staff after the payment proof is checked. If it has been longer than a few hours:\n\n1. Open Support → New ticket → Wallet & payments.\n2. Link the deposit from the list.\n3. Attach the payment screenshot (transaction ID visible).\n\nNever share your PIN or OTP with anyone — staff will never ask for it.",
                'ডিপোজিট এখনো আসেনি', "স্টাফ পেমেন্ট proof যাচাই করে ডিপোজিট approve করে। কয়েক ঘণ্টার বেশি হলে Support → New ticket → Wallet & payments, ডিপোজিট লিংক করুন ও স্ক্রিনশট দিন। কখনো PIN/OTP শেয়ার করবেন না।", true, 'deposit,pending,proof'],
            ['use-referral-code', 'referral-rewards', 'Can I use a referral code?',
                'Yes. Add a referral code when you sign up. Referral rewards follow the current referral settings and show in your account area.',
                'রেফারেল কোড?', 'হ্যাঁ, সাইন আপে কোড দিন। রিওয়ার্ড বর্তমান রেফারেল সেটিংস অনুযায়ী।', false, 'referral,code'],
            ['change-game-id', 'getting-started', 'Can I change my game ID or region?',
                'You can manage your game UID/IGN in Account → Game IDs (changes have a cooldown and are locked once verified). Play in the region listed on the match card so matchmaking stays fair. Contact Support if your game account changed.',
                'গেম ID/রিজিয়ন বদল?', 'Account → Game IDs থেকে UID/IGN বদলান (কুলডাউন আছে, ভেরিফাইড হলে লক)। গেম অ্যাকাউন্ট বদলালে Support-এ জানান।', false, 'game id,uid,region'],
            ['contact-support', 'support-help', 'How can I contact player support?',
                'Use the help center here: search first, then tap "Still need help?" to open a ticket. You can also use the chat bubble or email support with your username and match title. You get a notification for every reply.',
                'সাপোর্টে যোগাযোগ?', 'এখানে খুঁজুন, তারপর "Still need help?" চাপুন টিকেট খুলতে। প্রতিটি রিপ্লাইয়ের নোটিফিকেশন পাবেন।', true, 'contact,ticket,chat'],
            ['who-can-play', 'getting-started', 'Who can play in tournaments?',
                'You must meet the minimum age for your region and follow each game’s terms. Eligibility is shown on the match card before you join.',
                'কে খেলতে পারবে?', 'আপনার অঞ্চলের ন্যূনতম বয়স ও গেমের শর্ত মানতে হবে। যোগ্যতা ম্যাচ কার্ডে দেখা যায়।', false, 'eligibility,age'],
            ['dispute-match-result', 'tournaments', 'How do I dispute a match result?',
                "Open the match result page and use \"Open a dispute\", or go to Support → Disputes → New dispute and pick the match.\n\n- Disputes open after the match ends and close when the dispute window ends.\n- Upload the end-of-match screenshot or video before the evidence deadline.\n- A reviewer decides; if you disagree you can appeal once within the appeal window. A different reviewer handles appeals.\n- If the decision includes a refund or result correction, BAC is credited to your wallet automatically and you get a ledger reference.",
                'ম্যাচ রেজাল্ট নিয়ে আপত্তি কীভাবে?', 'রেজাল্ট পেজে "Open a dispute" চাপুন অথবা Support → Disputes থেকে ম্যাচ বাছুন। ডেডলাইনের আগে স্ক্রিনশট/ভিডিও দিন। রিভিউয়ারের সিদ্ধান্তে আপত্তি থাকলে একবার আপিল করা যায়।', true, 'dispute,result,appeal'],
            ['ticket-status-meaning', 'support-help', 'What do the ticket statuses mean?',
                "- New / Open: we received your ticket.\n- Assigned / In progress: an agent is working on it.\n- Waiting for you: we need information from you — reply to continue.\n- Escalated: a senior team member is looking at it.\n- Resolved: we think it is fixed. You can reopen within the reopen window and rate the support.\n- Closed: finished. Open a new ticket if you need more help.",
                'টিকেট স্ট্যাটাসের মানে', 'New/Open: পেয়েছি। Assigned/In progress: কাজ চলছে। Waiting for you: আপনার উত্তর দরকার। Escalated: সিনিয়র দেখছে। Resolved: সমাধান — নির্দিষ্ট সময়ের মধ্যে রিওপেন করা যায়। Closed: শেষ।', false, 'status,sla,reopen'],
            ['attach-evidence', 'support-help', 'How do I attach evidence safely?',
                'Attach screenshots (JPG, PNG, WebP) or PDFs to a ticket or dispute. Files are checked, stored privately and only visible to you and the support team through short-lived links. Do not upload passwords, PINs or full card numbers.',
                'নিরাপদে প্রমাণ সংযুক্ত করা', 'টিকেট বা ডিসপিউটে স্ক্রিনশট/PDF দিন। ফাইল যাচাই করে প্রাইভেটভাবে রাখা হয়, শুধু আপনি ও সাপোর্ট টিম দেখতে পারে।', false, 'attachment,evidence,privacy'],
            ['shop-order-problem', 'shop-orders', 'My shop order has a problem',
                'Open Support → New ticket → Shop & orders and link the order. For a missing delivery or wrong item you can also open a dispute on the order; refunds are only issued through the reviewed dispute flow.',
                'শপ অর্ডারে সমস্যা', 'Support → New ticket → Shop & orders, অর্ডার লিংক করুন। ডেলিভারি না এলে অর্ডারে ডিসপিউট খুলতে পারেন।', false, 'order,refund,shop'],
            ['deposits-withdrawals-speed', 'wallet-payments', 'How fast are BAC deposits and withdrawals?',
                'Deposits usually credit soon after staff confirm your proof. Withdrawals go through a short security check and typically land within a few minutes to a few hours.',
                'ডিপোজিট ও উইথড্র কত দ্রুত?', 'proof যাচাইয়ের পর ডিপোজিট দ্রুত যোগ হয়। উইথড্র সংক্ষিপ্ত নিরাপত্তা যাচাই শেষে কয়েক মিনিট থেকে কয়েক ঘণ্টায় পৌঁছে।', false, 'speed,deposit,withdraw'],
        ];
        foreach ($articles as $i => [$slug, $cat, $title, $body, $bnTitle, $bnBody, $featured, $tags]) {
            if (HelpArticle::where('slug', $slug)->exists()) {
                continue;
            }
            HelpArticle::create(['slug' => $slug, 'category_id' => $ids[$cat] ?? null, 'title' => $title, 'body' => $body, 'tags' => $tags,
                'translations' => ['bn' => ['title' => $bnTitle, 'body' => $bnBody]], 'is_published' => true, 'is_featured' => $featured, 'sort' => $i * 10]);
        }

        // canned replies (staff starter set — real, editable)
        $canned = [
            ['Ask for payment screenshot', 'wallet', "Thanks for reaching out. Please attach a screenshot of the payment that shows the transaction ID, amount and time. We'll check it right away."],
            ['Deposit approved', 'wallet', 'Good news — your deposit has been approved and the BAC is now in your wallet. Is there anything else we can help with?'],
            ['Need match evidence', 'tournament', 'To review this match we need the end-of-match screen (placement + kills) as a screenshot or short video. Please attach it here.'],
            ['Resolved — anything else?', null, "We've marked this as resolved. If the problem comes back you can reopen this ticket from the ticket page. Thanks for playing on BattleAsia!"],
        ];
        foreach ($canned as [$title, $cat, $body]) {
            \App\Models\SupportCannedReply::firstOrCreate(['title' => $title], ['category' => $cat, 'body' => $body, 'locale' => 'en', 'is_active' => true]);
        }
    }
}
