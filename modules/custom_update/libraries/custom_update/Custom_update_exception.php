<?php

defined('BASEPATH') or exit('No direct script access allowed');

/**
 * Exception with a language key. getMessage() is always English, for logs and the channel API, which documents
 * English errors; localized() is the text shown to the administrator in the current Perfex language.
 * Arguments may be other exceptions, which are rendered in the same language as the outer message.
 */
class Custom_update_exception extends Exception
{
    private $key;
    private $english;
    private $args;

    public function __construct($key, $english, array $args = [], ?Throwable $previous = null)
    {
        $this->key     = (string) $key;
        $this->english = (string) $english;
        $this->args    = $args;

        parent::__construct(self::format($this->english, $args, false), 0, $previous);
    }

    public function getKey()
    {
        return $this->key;
    }

    public function localized()
    {
        $line = html_entity_decode(
            Custom_update_resolver::text($this->key, $this->english),
            ENT_QUOTES | ENT_HTML5,
            'UTF-8'
        );

        try {
            return self::format($line, $this->args, true);
        } catch (ValueError | ArgumentCountError $e) {
            return self::format($this->english, $this->args, true);
        }
    }

    /**
     * Text for the administrator: localized for this exception type, the original message for any other.
     */
    public static function localize(Throwable $e)
    {
        return $e instanceof self ? $e->localized() : $e->getMessage();
    }

    private static function format($line, array $args, $localized)
    {
        if ($args === []) {
            return $line;
        }

        $values = array_map(static function ($arg) use ($localized) {
            if ($arg instanceof Throwable) {
                return $localized ? self::localize($arg) : $arg->getMessage();
            }

            return (string) $arg;
        }, array_values($args));

        return vsprintf($line, $values);
    }
}
