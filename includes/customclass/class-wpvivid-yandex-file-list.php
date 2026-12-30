<?php

if (!defined('WPVIVID_PLUGIN_DIR')) {
    die;
}

/** Experimental, side-effect-free preparation of WPvivid upload paths. */
final class WPvivid_Yandex_File_List
{
    /**
     * Return names for Attempt::create and their original paths. No filesystem
     * checks are made; the caller is responsible for the lifetime of the files.
     */
    public static function prepare($paths)
    {
        if (!is_array($paths) || !$paths || count($paths) > 10000) {
            throw new InvalidArgumentException('Invalid Yandex backup file list.');
        }
        $names = array();
        $by_name = array();
        foreach ($paths as $path) {
            if (!is_string($path) || $path === '' || preg_match('/[\x00-\x1f\x7f]/', $path) || strpos($path, '://') !== false) {
                throw new InvalidArgumentException('Invalid Yandex backup path.');
            }
            $parts = preg_split('~[\\\\/]~', $path);
            $name = end($parts);
            foreach ($parts as $part) {
                if ($part === '.' || $part === '..') {
                    throw new InvalidArgumentException('Invalid Yandex backup path.');
                }
            }
            if ($name === '' || strlen($name) > 200 || !preg_match('//u', $name) || strpos($name, ':') !== false) {
                throw new InvalidArgumentException('Invalid Yandex backup filename.');
            }
            // PHP converts integer-looking array keys; Attempt::get requires strings.
            $key = array($name => true);
            if (!is_string(key($key)) || array_key_exists($name, $by_name)) {
                throw new InvalidArgumentException('Invalid or duplicate Yandex backup filename.');
            }
            $names[] = $name;
            $by_name[$name] = $path;
        }
        return array('names' => $names, 'paths' => $by_name);
    }
}
