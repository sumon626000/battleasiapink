<?php

// Module 01 — Tournament & Match System. Every business rule here is admin-editable in the Settings Hub.
// Game keys used below: pubg | freefire | cod | mlbb | valorant (see App\Support\M01\Tournament::gameKey()).

$rule = fn (string $icon, string $title, string $text) => ['icon' => $icon, 'title' => $title, 'text' => $text];

return [
    'label' => 'Tournaments & matches',
    'description' => 'Room release, reminders, deadlines, result proof, scoring, game identities, rules and quick guide.',
    'group' => 'Gameplay',
    'order' => 1,
    'can_disable' => false,
    'permission' => 'settings.edit',
    'fields' => [
        // ---- Room release ----
        ['key' => 'room_release_minutes', 'type' => 'int', 'label' => 'Release room ID/password (minutes before start)', 'group' => 'Room release',
            'help' => 'Joined players see the room ID and password only from this many minutes before the start. A match can override it.',
            'default' => 15, 'min' => 0, 'max' => 1440, 'public' => true],
        ['key' => 'match_duration_minutes', 'type' => 'int', 'label' => 'Assumed match length (minutes)', 'group' => 'Room release',
            'help' => 'Used as the match end time when an admin has not pressed "End match". Proof uploads open at the end time.',
            'default' => 30, 'min' => 5, 'max' => 600, 'public' => true],

        // ---- Reminders ----
        ['key' => 'reminder_offsets', 'type' => 'list', 'item_type' => 'int', 'label' => 'Reminder times (minutes before start)', 'group' => 'Reminders',
            'help' => 'Joined players get a reminder at each of these offsets (in-app + email). Example: 15, 5, 1.',
            'default' => [15, 5, 1], 'max' => 10, 'public' => true],
        ['key' => 'room_ready_notify', 'type' => 'bool', 'label' => 'Notify when the room is released', 'group' => 'Reminders',
            'default' => true],

        // ---- Deadlines ----
        ['key' => 'join_close_minutes', 'type' => 'int', 'label' => 'Registration closes (minutes before start)', 'group' => 'Deadlines',
            'help' => '0 = players can join until the match starts.', 'default' => 0, 'min' => 0, 'max' => 1440, 'public' => true],
        ['key' => 'leave_cutoff_minutes', 'type' => 'int', 'label' => 'Cancel / refund cut-off (minutes before start)', 'group' => 'Deadlines',
            'help' => 'Players can leave a match and get the entry fee back only until this many minutes before the start.',
            'default' => 0, 'min' => 0, 'max' => 2880, 'public' => true],
        ['key' => 'proof_window_minutes', 'type' => 'int', 'label' => 'Proof submission window (minutes after match end)', 'group' => 'Deadlines',
            'default' => 120, 'min' => 5, 'max' => 10080, 'public' => true],
        ['key' => 'dispute_window_minutes', 'type' => 'int', 'label' => 'Dispute window (minutes after result / match end)', 'group' => 'Deadlines',
            'default' => 1440, 'min' => 5, 'max' => 20160, 'public' => true],

        // ---- Result proof ----
        ['key' => 'proof_screenshot_required', 'type' => 'bool', 'label' => 'Screenshot required', 'group' => 'Result proof', 'default' => true, 'public' => true],
        ['key' => 'proof_video_allowed', 'type' => 'bool', 'label' => 'Allow video proof', 'group' => 'Result proof', 'default' => true, 'public' => true],
        ['key' => 'proof_max_screenshots', 'type' => 'int', 'label' => 'Max screenshots per proof', 'group' => 'Result proof', 'default' => 4, 'min' => 1, 'max' => 10, 'public' => true],
        ['key' => 'proof_max_videos', 'type' => 'int', 'label' => 'Max videos per proof', 'group' => 'Result proof', 'default' => 1, 'min' => 0, 'max' => 3, 'public' => true],
        ['key' => 'proof_max_image_mb', 'type' => 'int', 'label' => 'Max screenshot size (MB)', 'group' => 'Result proof', 'default' => 5, 'min' => 1, 'max' => 20, 'public' => true],
        ['key' => 'proof_max_video_mb', 'type' => 'int', 'label' => 'Max video size (MB)', 'group' => 'Result proof',
            'help' => 'Also limited by the server upload_max_filesize / post_max_size.', 'default' => 50, 'min' => 1, 'max' => 500, 'public' => true],
        ['key' => 'proof_image_types', 'type' => 'list', 'item_type' => 'string', 'label' => 'Allowed screenshot types', 'group' => 'Result proof',
            'options' => ['image/jpeg' => 'JPEG', 'image/png' => 'PNG', 'image/webp' => 'WebP'], 'default' => ['image/jpeg', 'image/png', 'image/webp'], 'public' => true],
        ['key' => 'proof_video_types', 'type' => 'list', 'item_type' => 'string', 'label' => 'Allowed video types', 'group' => 'Result proof',
            'options' => ['video/mp4' => 'MP4', 'video/webm' => 'WebM'], 'default' => ['video/mp4', 'video/webm'], 'public' => true],
        ['key' => 'require_verified_proof_for_payout', 'type' => 'bool', 'label' => 'Require verified proof before paying a prize', 'group' => 'Result proof',
            'help' => 'When on, "Distribute winnings" is blocked while any prize winner has no verified proof.', 'default' => false],

        // ---- Scoring ----
        ['key' => 'scoring', 'type' => 'json', 'label' => 'Points table scoring', 'group' => 'Scoring',
            'help' => 'Per mode: "placement" = points for 1st, 2nd, 3rd ... (list), "kill" = points per kill. Team modes score placement once per team.',
            'default' => [
                'solo' => ['placement' => [15, 12, 10, 8, 6, 4, 2, 1, 1, 1], 'kill' => 1],
                'duo' => ['placement' => [15, 12, 10, 8, 6, 4, 2, 1, 1, 1], 'kill' => 1],
                'squad' => ['placement' => [15, 12, 10, 8, 6, 4, 2, 1, 1, 1, 0, 0], 'kill' => 1],
            ], 'public' => true],

        // ---- Game identity ----
        ['key' => 'identity_required', 'type' => 'bool', 'label' => 'Require a game UID/IGN to join', 'group' => 'Game identity', 'default' => true, 'public' => true],
        ['key' => 'legacy_clients_allowed', 'type' => 'bool', 'label' => 'Allow older app versions to join without confirming an identity', 'group' => 'Game identity',
            'help' => 'Older Android app builds do not send the identity confirmation. When on, their joins go through as before (the existing identity is used when there is one; otherwise the join is recorded as unconfirmed). The website always uses the strict flow.',
            'default' => true],
        ['key' => 'identity_legacy_pubg_id', 'type' => 'bool', 'label' => 'Use the old profile "PUBG ID" as the PUBG identity', 'group' => 'Game identity',
            'help' => 'Existing players (and the Android app) keep joining PUBG matches with the profile PUBG ID; it is copied into a PUBG identity on first join.',
            'default' => true],
        ['key' => 'identity_edit_cooldown_days', 'type' => 'int', 'label' => 'Identity edit cooldown (days)', 'group' => 'Game identity',
            'help' => 'After a change, the UID/IGN of that game is locked for this many days. 0 = no cooldown.', 'default' => 7, 'min' => 0, 'max' => 365, 'public' => true],
        ['key' => 'identity_edit_locked_when_verified', 'type' => 'bool', 'label' => 'Lock verified identities', 'group' => 'Game identity',
            'help' => 'Verified identities can only be changed by an admin.', 'default' => true, 'public' => true],
        ['key' => 'identity_rules', 'type' => 'json', 'label' => 'UID / IGN format per game', 'group' => 'Game identity',
            'help' => 'Per game key: uid_label, uid_regex (PCRE without delimiters), uid_help, ign_min, ign_max.',
            'default' => [
                'pubg' => ['uid_label' => 'PUBG Mobile Character ID', 'uid_regex' => '^[0-9]{8,12}$', 'uid_help' => '8–12 digits, Profile → Basic info.', 'ign_min' => 3, 'ign_max' => 16],
                'freefire' => ['uid_label' => 'Free Fire UID', 'uid_regex' => '^[0-9]{8,12}$', 'uid_help' => '8–12 digits, tap your avatar to copy.', 'ign_min' => 3, 'ign_max' => 20],
                'cod' => ['uid_label' => 'CODM UID', 'uid_regex' => '^[0-9]{10,20}$', 'uid_help' => '10–20 digits, Profile → Player ID.', 'ign_min' => 3, 'ign_max' => 20],
                'mlbb' => ['uid_label' => 'MLBB User ID (Zone)', 'uid_regex' => '^[0-9]{6,12}( ?\\([0-9]{3,5}\\))?$', 'uid_help' => 'e.g. 123456789 (2101).', 'ign_min' => 3, 'ign_max' => 20],
                'valorant' => ['uid_label' => 'Riot ID', 'uid_regex' => '^[^#]{3,16}#[A-Za-z0-9]{3,5}$', 'uid_help' => 'Name#TAG, e.g. Ace#BD01.', 'ign_min' => 3, 'ign_max' => 16],
            ], 'public' => true],

        // ---- Rules & guide ----
        ['key' => 'rules', 'type' => 'json', 'label' => 'Visual rules per game / mode', 'group' => 'Rules & guide',
            'help' => '{"<game key or default>": {"<solo|duo|squad|tdm|default>": [{icon, title, text}, ... 3–5 items]}}. Icons: shield, clock, camera, ban, users, target, wifi, trophy.',
            'default' => [
                'default' => [
                    'default' => [
                        $rule('clock', 'Be on time', 'Enter the room as soon as it is released. Late players lose their slot without refund.'),
                        $rule('shield', 'Fair play only', 'No hacks, emulators (unless allowed) or teaming. Cheating = ban and forfeited prize.'),
                        $rule('camera', 'Keep your proof', 'Screenshot the final result screen. Upload it here within the proof window.'),
                        $rule('users', 'Use your saved UID', 'Play with the UID/IGN you confirmed when joining, or rewards are held.'),
                    ],
                    'squad' => [
                        $rule('users', 'Full squad', 'Join with your squad mates; each member must register and confirm their UID.'),
                        $rule('clock', 'Be on time', 'Room ID and password unlock shortly before start. Enter the room right away.'),
                        $rule('target', 'Points = placement + kills', 'Team placement points plus every kill by your squad.'),
                        $rule('camera', 'Captain uploads proof', 'Screenshot the final squad standings and upload it within the window.'),
                        $rule('ban', 'No teaming', 'Cooperating with other squads gets every involved team disqualified.'),
                    ],
                    'tdm' => [
                        $rule('target', 'Kill target', 'First side to reach the kill target wins the round.'),
                        $rule('wifi', 'Stable connection', 'Disconnects are not replayed. Use a stable network.'),
                        $rule('camera', 'Screenshot the scoreboard', 'Upload the final scoreboard as proof.'),
                    ],
                ],
            ], 'public' => true],
        ['key' => 'quick_guide', 'type' => 'json', 'label' => 'Quick guide for new players', 'group' => 'Rules & guide',
            'help' => 'List of {icon, title, text} steps shown on match pages.',
            'default' => [
                $rule('users', 'Save your game UID', 'Add your UID and in-game name for each game once. We show it to you before every join.'),
                $rule('trophy', 'Join a match', 'Entry fee is taken from your BAC wallet. You can leave for a refund until the cut-off.'),
                $rule('clock', 'Get the room', 'Room ID and password unlock a few minutes before start. Tap to copy, then join in-game.'),
                $rule('camera', 'Upload proof', 'After the match, upload your result screenshot (and video if you have one).'),
                $rule('shield', 'Get paid', 'Once your proof is verified and results are final, prizes are credited to your wallet.'),
            ], 'public' => true],
    ],
];
