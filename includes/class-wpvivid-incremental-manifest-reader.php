<?php
/**
 * Experimental standalone JSON reader. Load class-wpvivid-incremental-chain.php
 * before calling decode(). The caller must bound input while reading it as well.
 * This validates one manifest, not a chain or an independently trusted hash.
 */
class WPvivid_Incremental_Manifest_Reader
{
    const MAX_DEPTH = 16;

    /** Decode at most $max_bytes bytes and return the existing normalized form. */
    public static function decode($json, $max_bytes)
    {
        if (!is_string($json) || !is_int($max_bytes) || $max_bytes < 0 || strlen($json) > $max_bytes) {
            throw new InvalidArgumentException('Invalid input or manifest byte limit exceeded');
        }
        // json_decode supplies strict JSON/UTF-8 and surrogate validation. Objects
        // remain objects until their schema has been checked.
        $value = json_decode($json, false, self::MAX_DEPTH + 1);
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new InvalidArgumentException('Invalid JSON, UTF-8, or nesting depth');
        }
        $offset = 0;
        self::scan_value($json, $offset, 0);
        if (!($value instanceof stdClass) || !isset($value->files, $value->deleted) ||
            (!($value->files instanceof stdClass) && $value->files !== array()) || !is_array($value->deleted)) {
            throw new InvalidArgumentException('Invalid manifest JSON types');
        }
        foreach ($value->files as $entry) {
            if (!($entry instanceof stdClass)) {
                throw new InvalidArgumentException('File entry must be an object');
            }
        }
        return WPvivid_Incremental_Chain::normalize(self::to_array($value, false, true));
    }

    private static function whitespace($json, &$offset)
    {
        $length = strlen($json);
        while ($offset < $length && strpos(" \t\r\n", $json[$offset]) !== false) {
            ++$offset;
        }
    }

    // Input is already known to be valid JSON. Decode each key separately so
    // differently escaped spellings compare by their actual UTF-8 bytes.
    private static function scan_string($json, &$offset)
    {
        $start = $offset++;
        while ($json[$offset] !== '"') {
            if ($json[$offset] === '\\') {
                ++$offset;
            }
            ++$offset;
        }
        ++$offset;
        return json_decode(substr($json, $start, $offset - $start));
    }

    private static function scan_value($json, &$offset, $depth)
    {
        self::whitespace($json, $offset);
        $char = $json[$offset];
        if ($char === '{' || $char === '[') {
            if (++$depth > self::MAX_DEPTH) {
                throw new InvalidArgumentException('Manifest nesting depth exceeded');
            }
            ++$offset;
            $end = $char === '{' ? '}' : ']';
            $keys = array();
            self::whitespace($json, $offset);
            while ($json[$offset] !== $end) {
                if ($char === '{') {
                    $key = self::scan_string($json, $offset);
                    // Prefix prevents PHP's implicit conversion of numeric keys.
                    $index = ':' . $key;
                    if (isset($keys[$index])) {
                        throw new InvalidArgumentException('Duplicate JSON object key');
                    }
                    $keys[$index] = true;
                    self::whitespace($json, $offset);
                    ++$offset; // colon
                }
                self::scan_value($json, $offset, $depth);
                self::whitespace($json, $offset);
                if ($json[$offset] === ',') {
                    ++$offset;
                    self::whitespace($json, $offset);
                } else {
                    break;
                }
            }
            ++$offset;
        } elseif ($char === '"') {
            self::scan_string($json, $offset);
        } elseif ($char === '-' || ($char >= '0' && $char <= '9')) {
            preg_match('/\G-?(?:0|[1-9][0-9]*)(?:\.[0-9]+)?(?:[eE][+-]?[0-9]+)?/', $json, $match, 0, $offset);
            $number = json_decode($match[0]);
            if (!is_int($number)) {
                throw new InvalidArgumentException('Only representable integer numbers are supported');
            }
            $offset += strlen($match[0]);
        } else {
            $offset += $char === 'f' ? 5 : 4; // false, true, null
        }
    }

    private static function to_array($value, $files_object = false, $root = false)
    {
        if ($value instanceof stdClass) {
            $result = array();
            foreach ($value as $key => $item) {
                $probe = array($key => true);
                if (!$files_object && !is_string(key($probe))) {
                    throw new InvalidArgumentException('JSON object key cannot be represented as a PHP string key');
                }
                $result[$key] = self::to_array($item, $root && $key === 'files');
            }
            return $result;
        }
        if (is_array($value)) {
            $result = array();
            foreach ($value as $item) {
                $result[] = self::to_array($item);
            }
            return $result;
        }
        return $value;
    }
}
