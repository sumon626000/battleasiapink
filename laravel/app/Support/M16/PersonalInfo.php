<?php

namespace App\Support\M16;

use App\Models\Follow;
use App\Models\LocationArea;
use App\Models\User;
use App\Support\Settings;

/** Module 16A — personal info fields, per-field visibility (privacy.fields), country/region/city lists. */
class PersonalInfo
{
    public const VIS = ['public', 'followers', 'private'];

    /** @return array<string,array{0:string,1:string}> */
    public static function countries(): array
    {
        static $list = null;

        return $list ??= require __DIR__.'/data/countries.php';
    }

    /** @return array{name:string,location:string,gender:string} */
    public static function visibility(User $u): array
    {
        $saved = (array) (((array) ($u->privacy ?? []))['fields'] ?? []);
        $out = [];
        foreach (['name' => 'privacy_default_name', 'location' => 'privacy_default_location', 'gender' => 'privacy_default_gender'] as $k => $setting) {
            $v = $saved[$k] ?? Settings::get("profile.{$setting}", 'private');
            $out[$k] = in_array($v, self::VIS, true) ? $v : 'private';
        }

        return $out;
    }

    public static function personal(User $u): array
    {
        $countries = self::countries();

        return [
            'firstName' => $u->first_name ?: '',
            'lastName' => $u->last_name ?: '',
            'country' => $u->country ?: '',
            'countryName' => $u->country && isset($countries[$u->country]) ? $countries[$u->country][0] : '',
            'region' => $u->region ?: '',
            'city' => $u->city ?: '',
            'gender' => $u->gender ?: '',
            'timezone' => $u->timezone ?: '',
            'language' => $u->language ?: '',
        ];
    }

    /** Fields of $u a viewer may see on the public profile (respecting per-field visibility). */
    public static function publicFields(User $u, ?User $viewer): array
    {
        $isSelf = $viewer && (string) $viewer->id === (string) $u->id;
        $vis = self::visibility($u);
        $follows = null;
        $can = function (string $level) use ($isSelf, $viewer, $u, &$follows): bool {
            if ($isSelf || $level === 'public') {
                return true;
            }
            if ($level === 'followers' && $viewer) {
                $follows ??= Follow::where('follower_id', $viewer->id)->where('following_id', $u->id)->exists();

                return $follows;
            }

            return false;
        };
        $p = self::personal($u);
        $out = [];
        if ($can($vis['name'])) {
            $out['firstName'] = $p['firstName'];
            $out['lastName'] = $p['lastName'];
        }
        if ($can($vis['location'])) {
            $out['country'] = $p['country'];
            $out['countryName'] = $p['countryName'];
            $out['region'] = $p['region'];
            $out['city'] = $p['city'];
        }
        if ($can($vis['gender'])) {
            $out['gender'] = $p['gender'];
        }

        return ['personalInfo' => $out];
    }

    /** @return array<int,array{id:string,name:string,cities:array<int,array{id:string,name:string}>}> */
    public static function regions(string $country): array
    {
        $rows = LocationArea::where('country', strtoupper($country))->where('active', true)->orderBy('sort')->orderBy('name')->get();
        $cities = $rows->where('type', 'city')->groupBy('parent_id');

        return $rows->where('type', 'region')->values()->map(fn ($r) => [
            'id' => (string) $r->id,
            'name' => $r->name,
            'cities' => ($cities[$r->id] ?? collect())->values()->map(fn ($c) => ['id' => (string) $c->id, 'name' => $c->name])->all(),
        ])->all();
    }
}
