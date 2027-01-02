<?php

namespace App\Ark\Operations\Workboard;

use Illuminate\Http\Request;

final class ShopBoardReturn
{
    public const SESSION_KEY = 'shop_board_return';

    /**
     * @var list<string>
     */
    private const KEYS = ['lane', 'q', 'tech', 'sort', 'dir', 'focus', 'focus_limit', 'page'];

    public static function remember(Request $request): void
    {
        $query = [];
        foreach (self::KEYS as $key) {
            $value = $request->query($key);
            if (is_scalar($value) && (string) $value !== '') {
                $query[$key] = (string) $value;
            }
        }

        $request->session()->put(self::SESSION_KEY, $query);
    }

    public static function url(): string
    {
        $query = session(self::SESSION_KEY, []);

        $user = auth()->user();
        if ($user instanceof \App\Models\User && ! $user->can(\App\Ark\Runtime\Authorization\ArkCapability::OperationsAccess->value)) {
            return route('operations.workboard');
        }

        return route('operations.index', is_array($query) ? $query : []);
    }
}
