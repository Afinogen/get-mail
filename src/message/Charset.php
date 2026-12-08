<?php

namespace afinogen89\getmail\message;

/**
 * Class Charset
 *
 * @package afinogen89\getmail\message
 */
class Charset
{
    /**
     * Названия кодировок из писем, которых нет в mbstring, и их замена
     *
     * @var array
     */
    private static $_aliases = [
        'ks_c_5601-1987'    => 'UHC',
        'ks_c_5601-1989'    => 'UHC',
        'ksc_5601'          => 'UHC',
        'ksc5601'           => 'UHC',
        'iso-8859-8-i'      => 'ISO-8859-8',
        'unicode-1-1-utf-7' => 'UTF-7',
    ];

    /**
     * Перекодирование строки в utf-8 из кодировки, указанной в письме.
     *
     * Кодировки, известные mbstring, перекодируются как и раньше. Если mbstring названия не знает
     * (в PHP 8 это ValueError, в PHP 7 - Warning), пробуем замену из списка и iconv,
     * а если не помогло - оставляем строку как есть, заменив байты, недопустимые в utf-8.
     *
     * @param string $string
     * @param string $charset
     *
     * @return string
     */
    public static function toUtf8($string, $charset)
    {
        $string = (string)$string;
        $charset = (string)$charset;

        $result = self::convertByMbstring($string, $charset);
        if ($result !== null) {
            return $result;
        }

        $name = strtolower(trim($charset, " \t\r\n\"'"));
        if (isset(self::$_aliases[$name])) {
            $name = self::$_aliases[$name];
        }

        if ($name !== '' && $name !== $charset) {
            $result = self::convertByMbstring($string, $name);
            if ($result !== null) {
                return $result;
            }
        }

        if ($name !== '') {
            $result = self::convertByIconv($string, $name);
            if ($result !== null) {
                return $result;
            }
        }

        return mb_convert_encoding($string, 'UTF-8', 'UTF-8');
    }

    /**
     * Перекодирование средствами mbstring
     *
     * @param string $string
     * @param string $charset
     *
     * @return string|null null, если mbstring не знает такой кодировки
     */
    private static function convertByMbstring($string, $charset)
    {
        $result = null;
        $isFailed = false;
        set_error_handler(
            function () use (&$isFailed) {
                $isFailed = true;

                return true;
            },
            E_WARNING
        );

        try {
            $result = mb_convert_encoding($string, 'UTF-8', $charset);
        } catch (\ValueError $e) {
            $isFailed = true;
        } finally {
            restore_error_handler();
        }

        if ($isFailed || !is_string($result)) {
            return null;
        }

        return $result;
    }

    /**
     * Перекодирование средствами iconv
     *
     * @param string $string
     * @param string $charset
     *
     * @return string|null null, если iconv нет или он не знает такой кодировки
     */
    private static function convertByIconv($string, $charset)
    {
        if (!function_exists('iconv')) {
            return null;
        }

        $result = null;
        set_error_handler(
            function () {
                return true;
            },
            E_WARNING | E_NOTICE
        );

        try {
            $result = iconv($charset, 'UTF-8//IGNORE', $string);
        } catch (\ValueError $e) {
            $result = null;
        } finally {
            restore_error_handler();
        }

        if (!is_string($result)) {
            return null;
        }

        return $result;
    }
}
