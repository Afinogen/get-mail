<?php

namespace afinogen89\getmail\protocol;

use afinogen89\getmail\protocol\Exception\ImapException;

/**
 * Class Imap
 *
 * @package afinogen89\getmail\protocol
 */
class Imap
{
    /** Сколько раз пробовать открыть ящик */
    public const OPEN_ATTEMPTS = 3;

    /** Пауза между попытками, микросекунды */
    public const OPEN_RETRY_PAUSE = 1000000;

    /** @var string */
    private $_host;

    /** @var int */
    private $_port;

    /** @var  resource */
    private $_stream;

    /** @var string */
    private $_protocol;

    /** @var string */
    private $_box;

    /**
     * Imap constructor.
     *
     * @param string      $host
     * @param int         $port
     * @param string|null $protocol
     */
    public function __construct(string $host, int $port, ?string $protocol = null)
    {
        $this->_host = $host;
        $this->_port = $port;

        if ($port == 143) {
            $this->_box = 'INBOX';
        } elseif ($port == 110) {
            $this->_protocol = '/pop3';
            $this->_box      = 'INBOX';
        } elseif ($port == 993) {
            $this->_protocol = '/imap/ssl';
            $this->_box      = 'INBOX';
        } elseif ($port == 995) {
            $this->_protocol = '/pop3/ssl/novalidate-cer';
        } elseif ($port == 119) {
            $this->_protocol = '/nntp';
        } else {
            throw new ImapException('Порт не поддерживается');
        }

        if ($protocol != null) {
            $this->_protocol = $protocol;
        }
    }

    /**
     * Заглушка
     *
     * @param string      $host
     * @param int|null  $port
     * @param false $ssl
     */
    public function connect($host, $port = null, $ssl = false)
    {

    }

    /**
     * Авторизация на сервере.
     *
     * Сервер может случайно отклонить соединение, поэтому ящик открываем в несколько попыток.
     * При неверном логине или пароле попытки не повторяем. Ошибки расширения imap после каждой
     * попытки забираем: иначе PHP выдаст их как E_NOTICE при завершении скрипта.
     *
     * @param string $login
     * @param string $password
     */
    public function login(string $login, string $password): void
    {
        $mailbox = '{'.$this->_host.':'.$this->_port.$this->_protocol.'}'.$this->_box;
        $errors  = [];

        for ($attempt = 1; $attempt <= self::OPEN_ATTEMPTS; $attempt++) {
            if ($attempt > 1) {
                usleep(self::OPEN_RETRY_PAUSE);
            }

            $stream = $this->open($mailbox, $login, $password);
            $errors = $this->takeErrors();
            if ($stream !== false) {
                $this->_stream = $stream;

                return;
            }

            if ($this->isAuthFailure($errors)) {
                break;
            }
        }

        throw new ImapException('Невозможно подключиться'.($errors ? ': '.implode('; ', $errors) : ''));
    }

    /**
     * Открытие ящика без предупреждения PHP о неудаче
     *
     * @param string $mailbox
     * @param string $login
     * @param string $password
     *
     * @return resource|\IMAP\Connection|false
     */
    private function open(string $mailbox, string $login, string $password)
    {
        set_error_handler(
            function () {
                return true;
            },
            E_WARNING | E_NOTICE
        );

        try {
            $stream = imap_open($mailbox, $login, $password);
        } finally {
            restore_error_handler();
        }

        return $stream;
    }

    /**
     * Ошибки и оповещения, накопленные расширением imap; при чтении оба списка очищаются
     *
     * @return string[]
     */
    private function takeErrors(): array
    {
        $errors = imap_errors();
        imap_alerts();

        return is_array($errors) ? array_values(array_unique($errors)) : [];
    }

    /**
     * Сервер ответил отказом на логин или пароль
     *
     * @param string[] $errors
     *
     * @return bool
     */
    private function isAuthFailure(array $errors): bool
    {
        foreach ($errors as $error) {
            if (preg_match('/authenticat|login|password|credential/i', $error)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Закрытие протокола
     */
    public function close(): void
    {
        imap_close($this->_stream);
    }

    /**
     * Получение кол-ва сообщений на сервере
     *
     * @return int
     */
    public function countMessages(): int
    {
        return imap_num_msg($this->_stream);
    }

    /**
     * Получение заголовков писем
     *
     * @param int $id
     *
     * @return string
     */
    public function getHeader($id)
    {
        return imap_fetchheader($this->_stream, $id);
    }

    /**
     * @param int $id
     *
     * @return string
     */
    public function getBody($id)
    {
        return imap_body($this->_stream, $id, FT_INTERNAL);
    }

    /**
     * @param int $id
     *
     * @return object
     */
    public function getStructure($id)
    {
        return imap_fetchstructure($this->_stream, $id);
    }

    /**
     * @param int $id
     *
     * @return bool
     */
    public function delete($id)
    {
        return imap_delete($this->_stream, $id);
    }

    /**
     * @return array
     */
    public function getAlerts()
    {
        return imap_alerts();
    }

    /**
     * @return array
     */
    public function getErrors()
    {
        return imap_errors();
    }

    /**
     * @return string
     */
    public function getLastError()
    {
        return imap_last_error();
    }
}
