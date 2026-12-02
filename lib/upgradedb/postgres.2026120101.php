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
CREATE OR REPLACE FUNCTION customerbalances_recalculate(affected_customers integer[])
    RETURNS void
    LANGUAGE plpgsql
AS $$
DECLARE
    affected_customer integer;
    calculated_balance numeric;
BEGIN
    IF current_setting('lms.customer_balance_updates', true) IN ('deferred', 'dirty') THEN
        IF current_setting('lms.customer_balance_updates', true) = 'deferred'
            AND cardinality(array_remove(affected_customers, NULL)) > 0 THEN
            PERFORM set_config('lms.customer_balance_updates', 'dirty', true);
        END IF;
        RETURN;
    END IF;
    affected_customers := ARRAY(
        SELECT DISTINCT customerid
        FROM unnest(affected_customers) AS affected(customerid)
        WHERE customerid IS NOT NULL
        ORDER BY customerid
    );
    FOREACH affected_customer IN ARRAY affected_customers LOOP
        PERFORM pg_advisory_xact_lock(hashtext('customerbalances'), affected_customer);
    END LOOP;
    FOREACH affected_customer IN ARRAY affected_customers LOOP
        -- Cascades may already have removed or renumbered the parent customer.
        IF NOT EXISTS (SELECT 1 FROM customers WHERE id = affected_customer) THEN
            DELETE FROM customerbalances WHERE customerid = affected_customer;
            CONTINUE;
        END IF;
        IF NOT EXISTS (SELECT 1 FROM cash WHERE customerid = affected_customer) THEN
            DELETE FROM customerbalances WHERE customerid = affected_customer;
        ELSE
            SELECT COALESCE(SUM(CASE WHEN COALESCE(cr.balanceexclude, 0) = 0
                THEN c.value * c.currencyvalue ELSE 0 END), 0)
            INTO calculated_balance
            FROM cash c
            LEFT JOIN receiptcontents rc ON rc.docid = c.docid AND rc.itemid = c.itemid
            LEFT JOIN cashregs cr ON cr.id = rc.regid
            WHERE c.customerid = affected_customer;
            UPDATE customerbalances SET balance = calculated_balance
            WHERE customerid = affected_customer;
            IF NOT FOUND THEN
                INSERT INTO customerbalances (customerid, balance)
                VALUES (affected_customer, calculated_balance);
            END IF;
        END IF;
    END LOOP;
END;
$$;

CREATE OR REPLACE FUNCTION customerbalances_lock_cash_receipts()
    RETURNS trigger
    LANGUAGE plpgsql
AS $$
DECLARE
    affected_documents integer[];
    affected_document integer;
BEGIN
    IF current_setting('lms.customer_balance_updates', true) IN ('deferred', 'dirty') THEN
        IF TG_OP = 'DELETE' THEN
            RETURN OLD;
        END IF;
        RETURN NEW;
    END IF;
    IF TG_OP = 'UPDATE' THEN
        IF OLD.value IS NOT DISTINCT FROM NEW.value
            AND OLD.currencyvalue IS NOT DISTINCT FROM NEW.currencyvalue
            AND OLD.customerid IS NOT DISTINCT FROM NEW.customerid
            AND OLD.docid IS NOT DISTINCT FROM NEW.docid
            AND OLD.itemid IS NOT DISTINCT FROM NEW.itemid THEN
            RETURN NEW;
        END IF;
        affected_documents := ARRAY[OLD.docid, NEW.docid];
    ELSIF TG_OP = 'DELETE' THEN
        affected_documents := ARRAY[OLD.docid];
    ELSE
        affected_documents := ARRAY[NEW.docid];
    END IF;

    FOR affected_document IN
        SELECT DISTINCT docid
        FROM unnest(affected_documents) AS affected(docid)
        WHERE docid IS NOT NULL
        ORDER BY docid
    LOOP
        PERFORM pg_advisory_xact_lock_shared(hashtext('customerbalances.receipts'), affected_document);
    END LOOP;

    -- This separate statement sees the committed receipt mapping after waiting
    -- for its document lock. SHARE also waits for a cash register flag update.
    -- Keep the query even for NULL docids: its relation lock protects TRUNCATE.
    PERFORM id
    FROM cashregs
    WHERE id IN (
        SELECT regid FROM receiptcontents
        WHERE docid = ANY(affected_documents)
    )
    ORDER BY id
    FOR SHARE;

    IF TG_OP = 'DELETE' THEN
        RETURN OLD;
    END IF;
    RETURN NEW;
END;
$$;

CREATE OR REPLACE FUNCTION customerbalances_lock_receipt_changes()
    RETURNS trigger
    LANGUAGE plpgsql
AS $$
DECLARE
    affected_documents integer[];
    affected_registers integer[];
    affected_document integer;
BEGIN
    IF current_setting('lms.customer_balance_updates', true) IN ('deferred', 'dirty') THEN
        IF TG_OP = 'DELETE' THEN
            RETURN OLD;
        END IF;
        RETURN NEW;
    END IF;
    IF TG_OP = 'UPDATE' THEN
        IF OLD.docid IS NOT DISTINCT FROM NEW.docid
            AND OLD.itemid IS NOT DISTINCT FROM NEW.itemid
            AND OLD.regid IS NOT DISTINCT FROM NEW.regid THEN
            RETURN NEW;
        END IF;
        affected_documents := ARRAY[OLD.docid, NEW.docid];
        affected_registers := ARRAY[OLD.regid, NEW.regid];
    ELSIF TG_OP = 'DELETE' THEN
        affected_documents := ARRAY[OLD.docid];
        affected_registers := ARRAY[OLD.regid];
    ELSE
        affected_documents := ARRAY[NEW.docid];
        affected_registers := ARRAY[NEW.regid];
    END IF;

    FOR affected_document IN
        SELECT DISTINCT docid
        FROM unnest(affected_documents) AS affected(docid)
        WHERE docid IS NOT NULL
        ORDER BY docid
    LOOP
        PERFORM pg_advisory_xact_lock(hashtext('customerbalances.receipts'), affected_document);
    END LOOP;
    PERFORM id FROM cashregs
    WHERE id = ANY(affected_registers)
    ORDER BY id
    FOR SHARE;

    IF TG_OP = 'DELETE' THEN
        RETURN OLD;
    END IF;
    RETURN NEW;
END;
$$;
SQL
);

$this->Execute("UPDATE dbinfo SET keyvalue = ? WHERE keytype = ?", array('2026120101', 'dbversion'));

$this->CommitTrans();
