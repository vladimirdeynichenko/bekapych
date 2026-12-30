<?php
/**
 * Incremental SHA-256 for an already-open, stable regular file.
 *
 * The caller must prevent writes for the entire lifetime of this object. Stat
 * checks detect some mutations, but are not a substitute for that guarantee.
 * Resume is in-process only: PHP hash contexts cannot be safely serialized.
 */
class WPvivid_File_Fingerprint
{
    const CHUNK_SIZE = 65536;
    const MAX_BYTES_PER_STEP = 1048576;

    private $stream;
    private $stat;
    private $context;
    private $offset = 0;
    private $finished = false;
    private $failed = false;

    public function __construct($stream)
    {
        if (!is_resource($stream) || get_resource_type($stream) !== 'stream') {
            throw new InvalidArgumentException('Expected an open file stream.');
        }
        $meta = stream_get_meta_data($stream);
        $stat = @fstat($stream);
        if (empty($meta['seekable']) || !isset($meta['wrapper_type']) || $meta['wrapper_type'] !== 'plainfile' || !is_array($stat) || !isset($stat['mode'], $stat['size'], $stat['dev'], $stat['ino'], $stat['mtime'], $stat['ctime']) ||
            ($stat['mode'] & 0170000) !== 0100000 || !is_int($stat['size']) || $stat['size'] < 0 || @fseek($stream, 0) !== 0) {
            throw new InvalidArgumentException('Expected a seekable regular file with a representable size.');
        }
        $this->stream = $stream;
        $this->stat = $stat;
        $this->context = hash_init('sha256');
    }

    /** Returns offset, done, and sha256 (only when done). */
    public function step($max_bytes)
    {
        if (!is_int($max_bytes) || $max_bytes < 1 || $max_bytes > self::MAX_BYTES_PER_STEP) {
            throw new InvalidArgumentException('Invalid step byte budget.');
        }
        if ($this->finished || $this->failed) {
            throw new LogicException('Fingerprint is no longer active.');
        }
        try {
            $this->check_file();
            if (@ftell($this->stream) !== $this->offset) {
                throw new RuntimeException('File position changed.');
            }
            $remaining = min($max_bytes, $this->stat['size'] - $this->offset);
            while ($remaining > 0) {
                $data = @fread($this->stream, min(self::CHUNK_SIZE, $remaining));
                if ($data === false || $data === '') {
                    throw new RuntimeException('File read failed.');
                }
                $length = strlen($data);
                hash_update($this->context, $data);
                $this->offset += $length;
                $remaining -= $length;
            }
            $this->check_file();
            $done = $this->offset === $this->stat['size'];
            $result = array('offset' => $this->offset, 'done' => $done);
            if ($done) {
                $result['sha256'] = hash_final($this->context);
                $this->finished = true;
            }
            return $result;
        } catch (Throwable $e) {
            $this->failed = true;
            throw new RuntimeException('Fingerprint failed; discard this state.');
        }
    }

    private function check_file()
    {
        if (!is_resource($this->stream)) {
            throw new RuntimeException('File closed.');
        }
        $stat = @fstat($this->stream);
        foreach (array('dev', 'ino', 'mode', 'size', 'mtime', 'ctime') as $key) {
            if (!is_array($stat) || !isset($stat[$key]) || $stat[$key] !== $this->stat[$key]) {
                throw new RuntimeException('File changed.');
            }
        }
    }
}
