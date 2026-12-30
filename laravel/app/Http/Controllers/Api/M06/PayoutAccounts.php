<?php

namespace App\Http\Controllers\Api\M06;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Crypt;

final class PayoutAccounts
{
    public function __invoke(Request $request)
    {
        $id = $request->attributes->get('authUser')->id;
        $result = DB::transaction(function () use ($id, $request) {
            $user = DB::table('users')->where('id', $id)->lockForUpdate()->first();
            abort_unless($user, 401);
            $country = strtoupper((string) $user->country);
            if (!$country && app()->environment('local')) {
                $country = DB::table('bac_agents')->where('user_id', $id)->where('status', 'sandbox')->value('country') ?: '';
            }
            $market = DB::table('bac_agent_markets')->where('country', $country)->where('enabled', 1)->first();
            $methods = array_values(array_filter(explode(',', (string) ($market->payout_methods ?? ''))));
            $accounts = DB::table('p2p_payout_accounts')->where('user_id', $id)->where('country', $country);
            if ($request->isMethod('post')) {
                $input = $request->validate([
                    'action'=>'required|in:add,edit,delete,default',
                    'id'=>'required_unless:action,add|integer|min:1',
                ]);
                $action = $input['action'];
                $target = (clone $accounts)->where('id', $input['id'] ?? 0);
                $old = $target->first();
                abort_if($action !== 'add' && !$old, 404);
                $reset = fn () => (clone $accounts)->update(['is_default'=>false]);
                if ($action === 'delete') {
                    $target->delete();
                    if ($old->is_default) {
                        $next = (clone $accounts)->whereIn('method', $methods)->oldest('id')->value('id');
                        if ($next) (clone $accounts)->where('id', $next)->update(['is_default'=>true]);
                    }
                } elseif ($action === 'default') {
                    abort_unless(in_array($old->method, $methods, true), 422, 'Method unavailable.');
                    $reset();
                    $target->update(['is_default'=>true]);
                } else {
                    $d = $request->validate([
                        'method'=>['required','string',\Illuminate\Validation\Rule::in($methods)],
                        'holder'=>['required','string','max:100','regex:/^[\pL\pM .’\x27-]+$/u'],
                        'account'=>['required','string','min:5','max:64','regex:/^[+a-zA-Z0-9][a-zA-Z0-9@._ -]+$/D'],
                    ]);
                    $key = fn ($s) => strtolower(str_replace([' ', '-'], '', $s));
                    foreach ((clone $accounts)->where('method',$d['method'])->get() as $row) {
                        if ($action === 'edit' && $row->id === $old->id) continue;
                        abort_if($key(Crypt::decrypt($row->details)['account']) === $key($d['account']), 422, 'Account already saved.');
                    }
                    $values = ['method'=>$d['method'], 'details'=>Crypt::encrypt(['holder'=>$d['holder'],'account'=>$d['account']]), 'updated_at'=>now()];
                    if ($action === 'edit') {
                        $target->update($values);
                    } else {
                        abort_if($accounts->count() >= 10, 422, 'Maximum 10 accounts.');
                        $first = !(clone $accounts)->whereIn('method',$methods)->where('is_default',true)->exists();
                        if ($first) $reset();
                        DB::table('p2p_payout_accounts')->insert($values + ['country'=>$country,'user_id'=>$id,'is_default'=>$first,'created_at'=>now()]);
                    }
                }
            }
            $rows = $accounts->orderByDesc('is_default')->orderBy('id')->get()->map(function ($row) use ($methods) {
                $details = Crypt::decrypt($row->details);
                return ['id'=>$row->id,'method'=>$row->method,'holder'=>$details['holder'],
                    'last'=>substr($details['account'],-4),'available'=>in_array($row->method,$methods,true),'primary'=>(bool)$row->is_default];
            });
            return compact('country','methods','rows');
        });
        return response()->json(['status'=>true,'data'=>$result])->header('Cache-Control','private, no-store');
    }
}
