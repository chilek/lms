<?php

/*
 * LMS version 1.11-git
 *
 *  (C) Copyright 2001-2026 LMS Developers
 *
 *  This program is free software; you can redistribute it and/or modify
 *  it under the terms of the GNU General Public License Version 2 as
 *  published by the Free Software Foundation.
 *
 *  This program is distributed in the hope that it will be useful,
 *  but WITHOUT ANY WARRANTY; without even the implied warranty of
 *  MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 *  GNU General Public License for more details.
 *
 *  You should have received a copy of the GNU General Public License
 *  along with this program; if not, write to the Free Software
 *  Foundation, Inc., 59 Temple Place - Suite 330, Boston, MA 02111-1307,
 *  USA.
 *
 */

$this->BeginTrans();

$this->Execute(<<<'SQL'
CREATE OR REPLACE FUNCTION customerbalances_defer_updates()
    RETURNS void
    LANGUAGE plpgsql
AS $$
BEGIN
    -- Serialize billing transactions before any writes. Ordinary payments
    -- use the separate source-write lock only.
    PERFORM pg_advisory_xact_lock(hashtextextended('lms.customerbalances.billing', 0));
    PERFORM set_config('lms.customer_balance_updates', 'deferred', true);
END;
$$;

CREATE OR REPLACE FUNCTION customerbalances_lock_source_write()
    RETURNS trigger
    LANGUAGE plpgsql
AS $$
BEGIN
    IF TG_OP = 'TRUNCATE' THEN
        -- TRUNCATE already holds ACCESS EXCLUSIVE. Never wait for the rebuild
        -- or a writer that might need to read one of the truncated tables.
        IF NOT pg_try_advisory_xact_lock(hashtextextended('lms.customerbalances.rebuild', 0)) THEN
            RAISE EXCEPTION USING ERRCODE = '55P03',
                MESSAGE = 'Unable to truncate while customer balances are being updated.';
        END IF;
    ELSE
        PERFORM pg_advisory_xact_lock_shared(hashtextextended('lms.customerbalances.rebuild', 0));
    END IF;
    RETURN NULL;
END;
$$;

CREATE TRIGGER cash_customerbalances_source_write_trigger
    BEFORE INSERT OR UPDATE OR DELETE OR TRUNCATE ON cash
    FOR EACH STATEMENT EXECUTE PROCEDURE customerbalances_lock_source_write();

CREATE TRIGGER receiptcontents_customerbalances_source_write_trigger
    BEFORE INSERT OR UPDATE OR DELETE OR TRUNCATE ON receiptcontents
    FOR EACH STATEMENT EXECUTE PROCEDURE customerbalances_lock_source_write();

CREATE TRIGGER cashregs_customerbalances_source_write_trigger
    BEFORE INSERT OR UPDATE OR DELETE OR TRUNCATE ON cashregs
    FOR EACH STATEMENT EXECUTE PROCEDURE customerbalances_lock_source_write();

-- Rebuilding inserts foreign keys to customers. Guard changes to those keys
-- before taking a row lock, including operations that cascade to cash.
CREATE TRIGGER customers_customerbalances_source_write_trigger
    BEFORE UPDATE OF id OR DELETE OR TRUNCATE ON customers
    FOR EACH STATEMENT EXECUTE PROCEDURE customerbalances_lock_source_write();

CREATE OR REPLACE FUNCTION customerbalances_refresh()
    RETURNS void
    LANGUAGE plpgsql
    SET lock_timeout = '1s'
AS $$
BEGIN
    -- Do not queue for an exclusive lock while holding a shared writer lock:
    -- another transaction may already be waiting for rows held by billing.
    FOR attempt IN 1..3 LOOP
        EXIT WHEN pg_try_advisory_xact_lock(hashtextextended('lms.customerbalances.rebuild', 0));
        IF attempt = 3 THEN
            RAISE EXCEPTION USING ERRCODE = '55P03',
                MESSAGE = 'Unable to acquire the customer balance rebuild lock after 3 attempts.';
        END IF;
        PERFORM pg_sleep(1);
    END LOOP;
    DELETE FROM customerbalances;
    INSERT INTO customerbalances (customerid, balance) (
        SELECT
            cash.customerid,
            COALESCE(SUM(CASE WHEN COALESCE(cr.balanceexclude, 0) = 0
                THEN cash.value * currencyvalue ELSE 0 END), 0)
        FROM cash
        LEFT JOIN receiptcontents rc ON rc.docid = cash.docid AND rc.itemid = cash.itemid
        LEFT JOIN cashregs cr ON cr.id = rc.regid
        WHERE cash.customerid IS NOT NULL
        GROUP BY cash.customerid
    );
END;
$$;
SQL
);

$this->Execute("UPDATE dbinfo SET keyvalue = ? WHERE keytype = ?", ['2026120400', 'dbversion']);

$this->CommitTrans();
