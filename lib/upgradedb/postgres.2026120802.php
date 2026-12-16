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
    RETURNS boolean
    LANGUAGE plpgsql
    SET lock_timeout = '1s'
AS $$
BEGIN
    -- Reject concurrent billing runs before acquiring the source-write lock.
    IF NOT pg_try_advisory_xact_lock(hashtext('lms.customerbalances.billing'), 0) THEN
        RETURN false;
    END IF;
    -- Acquire the exclusive lock before any billing writes, not by upgrading
    -- a shared writer lock after taking row locks.
    PERFORM pg_advisory_xact_lock(hashtext('lms.customerbalances.rebuild'), 0);
    PERFORM set_config('lms.customer_balance_updates', 'deferred', true);
    RETURN true;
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
        IF NOT pg_try_advisory_xact_lock(hashtext('lms.customerbalances.rebuild'), 0) THEN
            RAISE EXCEPTION USING ERRCODE = '55P03',
                MESSAGE = 'Unable to truncate while customer balances are being updated.';
        END IF;
    ELSE
        PERFORM pg_advisory_xact_lock_shared(hashtext('lms.customerbalances.rebuild'), 0);
    END IF;
    RETURN NULL;
END;
$$;

DROP TRIGGER IF EXISTS cash_customerbalances_source_write_trigger ON cash;
CREATE TRIGGER cash_customerbalances_source_write_trigger
    BEFORE INSERT OR UPDATE OR DELETE OR TRUNCATE ON cash
    FOR EACH STATEMENT EXECUTE PROCEDURE customerbalances_lock_source_write();

DROP TRIGGER IF EXISTS receiptcontents_customerbalances_source_write_trigger ON receiptcontents;
CREATE TRIGGER receiptcontents_customerbalances_source_write_trigger
    BEFORE INSERT OR UPDATE OR DELETE OR TRUNCATE ON receiptcontents
    FOR EACH STATEMENT EXECUTE PROCEDURE customerbalances_lock_source_write();

DROP TRIGGER IF EXISTS cashregs_customerbalances_source_write_trigger ON cashregs;
CREATE TRIGGER cashregs_customerbalances_source_write_trigger
    BEFORE INSERT OR UPDATE OR DELETE OR TRUNCATE ON cashregs
    FOR EACH STATEMENT EXECUTE PROCEDURE customerbalances_lock_source_write();

-- Rebuilding inserts foreign keys to customers. Guard changes to those keys
-- before taking a row lock, including operations that cascade to cash.
DROP TRIGGER IF EXISTS customers_customerbalances_source_write_trigger ON customers;
CREATE TRIGGER customers_customerbalances_source_write_trigger
    BEFORE UPDATE OF id OR DELETE OR TRUNCATE ON customers
    FOR EACH STATEMENT EXECUTE PROCEDURE customerbalances_lock_source_write();

CREATE OR REPLACE FUNCTION customerbalances_refresh()
    RETURNS void
    LANGUAGE plpgsql
    SET lock_timeout = '1s'
AS $$
BEGIN
    -- Billing already holds this lock. Standalone rebuilds acquire it here
    -- before modifying balances, with the function's lock timeout.
    PERFORM pg_advisory_xact_lock(hashtext('lms.customerbalances.rebuild'), 0);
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

$this->Execute("UPDATE dbinfo SET keyvalue = ? WHERE keytype = ?", ['2026120802', 'dbversion']);

$this->CommitTrans();
