<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * MySQL error 1449: DEFINER bfboy3nx0ri5kfy2@% no longer exists.
 * Recreate trigger + procedures under CURRENT_USER so INSERT order_items works.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::unprepared('DROP TRIGGER IF EXISTS `after_order_item_insert`');

        DB::unprepared(<<<'SQL'
CREATE TRIGGER `after_order_item_insert` AFTER INSERT ON `order_items` FOR EACH ROW
BEGIN
    DECLARE user_id_val INT;
    DECLARE total_pv INT;
    DECLARE total_bv INT;

    SELECT user_id INTO user_id_val FROM orders WHERE id = NEW.order_id;

    SELECT SUM(pv_value) INTO total_pv
    FROM order_items oi
    INNER JOIN orders o ON oi.order_id = o.id
    WHERE o.user_id = user_id_val
    AND o.payment_status = 'completed'
    AND MONTH(o.created_at) = MONTH(NOW())
    AND YEAR(o.created_at) = YEAR(NOW());

    SELECT SUM(bv_value) INTO total_bv
    FROM order_items oi
    INNER JOIN orders o ON oi.order_id = o.id
    WHERE o.user_id = user_id_val
    AND o.payment_status = 'completed'
    AND MONTH(o.created_at) = MONTH(NOW())
    AND YEAR(o.created_at) = YEAR(NOW());

    UPDATE users SET
        monthly_pv = COALESCE(total_pv, 0),
        monthly_bv = COALESCE(total_bv, 0)
    WHERE id = user_id_val;
END
SQL);

        DB::unprepared('DROP PROCEDURE IF EXISTS `CreateIndexSafely`');
        DB::unprepared(<<<'SQL'
CREATE PROCEDURE `CreateIndexSafely`(
    IN `tableName` VARCHAR(255),
    IN `indexName` VARCHAR(255),
    IN `indexDefinition` TEXT
)
BEGIN
    DECLARE tableExists INT DEFAULT 0;
    DECLARE indexExists INT DEFAULT 0;

    SELECT COUNT(*) INTO tableExists
    FROM INFORMATION_SCHEMA.TABLES
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = tableName;

    IF tableExists > 0 THEN
        SELECT COUNT(*) INTO indexExists
        FROM INFORMATION_SCHEMA.STATISTICS
        WHERE TABLE_SCHEMA = DATABASE()
          AND TABLE_NAME = tableName
          AND INDEX_NAME = indexName;

        IF indexExists = 0 THEN
            SET @sql = CONCAT('CREATE INDEX ', indexName, ' ON ', tableName, ' ', indexDefinition);
            PREPARE stmt FROM @sql;
            EXECUTE stmt;
            DEALLOCATE PREPARE stmt;
        END IF;
    END IF;
END
SQL);

        DB::unprepared('DROP PROCEDURE IF EXISTS `update_all_team_pv`');
        DB::unprepared(<<<'SQL'
CREATE PROCEDURE `update_all_team_pv`()
BEGIN
    DECLARE done INT DEFAULT FALSE;
    DECLARE uid INT;
    DECLARE total_pv INT;
    DECLARE total_bv INT;
    DECLARE user_count INT;
    DECLARE cur CURSOR FOR
        SELECT id FROM users WHERE is_active = 1;
    DECLARE CONTINUE HANDLER FOR NOT FOUND SET done = TRUE;

    DROP TEMPORARY TABLE IF EXISTS temp_team_pv_calc;
    CREATE TEMPORARY TABLE temp_team_pv_calc (
        user_id INT PRIMARY KEY,
        team_pv INT DEFAULT 0,
        team_bv INT DEFAULT 0,
        total_members INT DEFAULT 0
    );

    INSERT INTO temp_team_pv_calc (user_id)
    SELECT id FROM users WHERE is_active = 1;

    OPEN cur;

    read_loop: LOOP
        FETCH cur INTO uid;
        IF done THEN
            LEAVE read_loop;
        END IF;

        WITH RECURSIVE team_tree AS (
            SELECT
                id,
                pv_balance,
                bv_balance,
                1 AS depth
            FROM users
            WHERE parrain_id = uid AND is_active = 1

            UNION ALL

            SELECT
                u.id,
                u.pv_balance,
                u.bv_balance,
                tt.depth + 1
            FROM users u
            INNER JOIN team_tree tt ON u.parrain_id = tt.id
            WHERE u.is_active = 1
                AND tt.depth < 9
        )
        SELECT
            COALESCE(SUM(pv_balance), 0),
            COALESCE(SUM(bv_balance), 0),
            COUNT(*)
        INTO total_pv, total_bv, user_count
        FROM team_tree;

        UPDATE temp_team_pv_calc
        SET
            team_pv = total_pv,
            team_bv = total_bv,
            total_members = user_count
        WHERE temp_team_pv_calc.user_id = uid;
    END LOOP;

    CLOSE cur;

    UPDATE users u
    INNER JOIN temp_team_pv_calc t ON t.user_id = u.id
    SET
        u.team_pv = t.team_pv,
        u.team_bv = t.team_bv,
        u.total_team = t.total_members
    WHERE u.is_active = 1;

    DROP TEMPORARY TABLE temp_team_pv_calc;
END
SQL);
    }

    public function down(): void
    {
        // Intentionally empty: restoring the broken DEFINER would break sales again.
    }
};
