<?php

namespace App\Support;

/**
 * A person's name typed all in capitals (or all lowercase), put in name case. A name with both cases is
 * left as typed: someone meant it ("dela Cruz", "DeGuzman").
 */
final class NameCase
{
    public static function fix(?string $name): ?string
    {
        if ($name === null || ($name !== mb_strtoupper($name) && $name !== mb_strtolower($name))) {
            return $name;
        }

        // A capital wherever a letter does not follow another: after a space, hyphen, apostrophe or period.
        $name = preg_replace_callback('/(?<!\p{L})\p{L}/u', fn ($m) => mb_strtoupper($m[0]), mb_strtolower($name));
        $name = preg_replace_callback('/\bMc\K\p{Ll}/u', fn ($m) => mb_strtoupper($m[0]), $name);

        // Generational numbers stay in capitals.
        return preg_replace_callback('/\b(?:Ii|Iii|Iv|Vi|Vii|Viii|Ix)\b/u', fn ($m) => mb_strtoupper($m[0]), $name);
    }
}
