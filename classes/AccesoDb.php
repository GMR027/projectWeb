<?php

namespace Classes;

/** Acceso a la base para las clases estáticas (antes cada una tenía su copia privada de db/filas/esc/corto) */
trait AccesoDb
{
    private static function db(): \mysqli
    {
        return $GLOBALS['db'];
    }

    /** Filas de un SELECT; vacío si la consulta falla (p. ej. tabla que aún no existe) */
    private static function filas(string $sql): array
    {
        try {
            $r = self::db()->query($sql);
            return $r ? $r->fetch_all(MYSQLI_ASSOC) : [];
        } catch (\Throwable $e) {
            return [];
        }
    }

    private static function esc($v): string
    {
        return self::db()->real_escape_string((string)$v);
    }

    /**
     * Abre una transacción que también sirve dentro de otra. En MySQL un segundo BEGIN confirma lo que estaba abierto (un ensayo dejaría de poder
     * cancelarse), así que si ya hay una se usa un punto de guardado. Devuelve true si es propia; pásalo a confirmarTx() y a cancelarTx().
     */
    private static function abrirTx(): bool
    {
        $db = self::db();
        try {
            $db->query('SET TRANSACTION READ WRITE');   // no cambia nada; falla con 1568 si ya hay una transacción en curso
        } catch (\mysqli_sql_exception $e) {
            if ((int)$e->getCode() !== 1568) throw $e;
            $db->query('SAVEPOINT pw_anidada');
            return false;
        }
        $db->begin_transaction();
        return true;
    }

    private static function confirmarTx(bool $propia): void
    {
        $propia ? self::db()->commit() : self::db()->query('RELEASE SAVEPOINT pw_anidada');
    }

    /** Anidada: si el punto de guardado ya no existe (p. ej. un bloqueo mutuo canceló todo) la excepción sube para que quien abrió se entere */
    private static function cancelarTx(bool $propia): void
    {
        $propia ? self::db()->rollback() : self::db()->query('ROLLBACK TO SAVEPOINT pw_anidada');
    }

    private static function corto(?string $t, int $n): string
    {
        $t = trim((string)preg_replace('/\s+/u', ' ', (string)$t));
        return mb_strlen($t) > $n ? mb_substr($t, 0, $n - 1) . '…' : $t;
    }
}
