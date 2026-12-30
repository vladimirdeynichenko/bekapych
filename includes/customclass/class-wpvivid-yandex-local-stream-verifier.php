<?php
/**
 * Experimental offline verifier. Not connected to the Yandex transport or WPvivid.
 *
 * The caller supplies an already open readable binary stream positioned at the
 * first byte to verify, an exact nonnegative size, an independently trusted
 * SHA-256 (64 ASCII hex characters), and a nonnegative maximum size. Verification
 * covers the remaining bytes through EOF, not necessarily the entire file.
 * It reads at most expected size plus one byte, and never writes or closes the
 * stream. On success the cursor is at EOF; on failure it is unspecified. Invalid
 * arguments are rejected before reading. The caller must prevent concurrent
 * modification and cursor use; reads may block. Stream wrappers may buffer data.
 * A match does not prove remote ownership, provenance, or subsequent stability.
 *
 * Returns true on a match, false on a size or digest mismatch. Invalid arguments
 * throw InvalidArgumentException; read failures throw a generic RuntimeException.
 */
final class BCS_Yandex_Local_Stream_Verifier {
    public static function verify($stream, $expected_size, $expected_sha256, $max_size) {
        if (!is_resource($stream) || get_resource_type($stream) !== 'stream'
            || !is_int($expected_size) || $expected_size < 0
            || !is_int($max_size) || $max_size < 0 || $expected_size > $max_size
            || !is_string($expected_sha256) || !preg_match('/\A[0-9a-fA-F]{64}\z/', $expected_sha256)) {
            throw new InvalidArgumentException('Invalid verifier input.');
        }
        $meta = stream_get_meta_data($stream);
        if (!isset($meta['mode']) || !preg_match('/[r+]/', $meta['mode'])) {
            throw new InvalidArgumentException('Stream is not readable.');
        }
        set_error_handler(function () { throw new RuntimeException('Stream read failed.'); });
        try {
            $hash = hash_init('sha256');
            $remaining = $expected_size;
            while ($remaining > 0) {
                $chunk = @fread($stream, min(65536, $remaining));
                if ($chunk === false || ($chunk === '' && !feof($stream))) {
                    throw new RuntimeException('Stream read failed.');
                }
                if ($chunk === '') {
                    return false;
                }
                $remaining -= strlen($chunk);
                hash_update($hash, $chunk);
            }
            $extra = @fread($stream, 1);
            if ($extra === false || ($extra === '' && !feof($stream))) {
                throw new RuntimeException('Stream read failed.');
            }
            if ($extra !== '') {
                return false;
            }
            return hash_equals(strtolower($expected_sha256), hash_final($hash));
        } catch (Throwable $e) {
            throw new RuntimeException('Stream read failed.');
        } finally {
            restore_error_handler();
        }
    }
}
