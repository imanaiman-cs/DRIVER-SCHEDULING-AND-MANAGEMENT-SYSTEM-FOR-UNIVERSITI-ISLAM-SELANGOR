-- Renames Stage 1 rule R04 from Driver Leave (R04_LEAVE / on_approved_leave)
-- to Driver Unavailability (R04_UNAVAILABLE / has_approved_unavailability),
-- reflecting that DSMS tracks driver availability via approved schedule_change
-- records rather than integrating with the UIS leave management system.
-- Safe to run multiple times:   mysql -uroot dsms_db < database/migrations/2026-12-13-rename-r04-unavailable.sql
UPDATE filter_rule
   SET rule_code   = 'R04_UNAVAILABLE',
       rule_name   = 'Driver Unavailability',
       fact        = 'has_approved_unavailability',
       description = 'Remove the driver with an approved schedule change (unavailability) on the trip date'
 WHERE rule_code = 'R04_LEAVE' OR fact = 'on_approved_leave';
