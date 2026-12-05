<?php

// OpenRiC reference service - one-time export for the split from Heratio (docs/plans/2026-12-05-heratio-split.md).
// Writes one SQL file: the schema of every table the service uses, then the rows it may take with it.
// What it serves (published descriptions and everything about them, agents, places, vocabularies) is copied; what it
// does not serve is left behind: unpublished descriptions, Heratio's logins, donor and rights-holder details, logs,
// keys and settings. What is served does not change. Reads Heratio only; writes nothing to any database.
// Copyright (C) 2026 Johan Pieterse / Plain Sailing Information Systems
// SPDX-License-Identifier: AGPL-3.0-or-later

namespace App\Console\Commands;

use AhgRic\Support\Visibility;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SplitExport extends Command
{
    protected $signature = 'openric:split-export {file : Where to write the SQL}';

    protected $description = 'Export the schema and the served data from Heratio for the split (reads only)';

    /** Every table the service reads or writes (found in its code on 5 December 2026). */
    public const TABLES = [
        'access_log', 'access_request', 'accession', 'accession_i18n', 'acl_group', 'acl_group_i18n', 'acl_permission',
        'acl_user_group', 'actor', 'actor_i18n', 'ahg_ai_job', 'ahg_api_key', 'ahg_api_log', 'ahg_api_rate_limit',
        'ahg_condition_photo', 'ahg_doi', 'ahg_dropdown', 'ahg_dropdown_column_map', 'ahg_settings', 'ahg_tts_settings',
        'ahg_webhook', 'ahg_webhook_delivery', 'aip', 'atom_data_mapping', 'atom_plugin', 'audit_log', 'clipboard_save',
        'clipboard_save_item', 'contact_information', 'contact_information_i18n', 'cron_schedule', 'dam_asset',
        'digital_object', 'digital_object_metadata', 'display_object_config', 'donor', 'event', 'event_i18n',
        'failed_jobs', 'finding_aid', 'function_object', 'function_object_i18n', 'gallery_artwork', 'granted_right',
        'icip_access_restriction', 'information_object', 'information_object_i18n', 'integrity_dead_letter',
        'integrity_disposition_queue', 'integrity_ledger', 'integrity_legal_hold', 'integrity_retention_policy',
        'integrity_run', 'integrity_schedule', 'job', 'keymap', 'library_item', 'mandate', 'menu', 'menu_i18n',
        'museum_object', 'note', 'note_i18n', 'object', 'object_term_relation', 'openric_audit_log', 'openric_key_request',
        'openric_open_write', 'openric_question', 'openric_usage', 'other_name', 'other_name_i18n', 'personal_data_log',
        'physical_object', 'physical_object_i18n', 'premis_object', 'property', 'property_i18n', 'relation', 'relation_i18n',
        'repository', 'repository_i18n', 'ric_activity', 'ric_activity_i18n', 'ric_instantiation', 'ric_instantiation_i18n',
        'ric_occupation', 'ric_orphan_tracking', 'ric_place', 'ric_place_i18n', 'ric_relation_meta', 'ric_rule',
        'ric_rule_i18n', 'ric_sync_log', 'ric_sync_queue', 'ric_sync_status', 'rights', 'rights_holder', 'rights_i18n',
        'security_access_condition_link', 'security_level', 'security_level_i18n', 'setting', 'setting_i18n', 'slug',
        'spectrum_condition_check', 'spectrum_loan_out', 'spectrum_valuation', 'spectrum_workflow_state', 'static_page',
        'static_page_i18n', 'status', 'taxonomy', 'taxonomy_i18n', 'term', 'term_i18n', 'user', 'user_security_clearance',
    ];

    /** Served content: copied, less every row that touches something left behind. */
    public const CONTENT = [
        'object', 'slug', 'status', 'information_object', 'information_object_i18n', 'actor', 'actor_i18n', 'repository',
        'repository_i18n', 'contact_information', 'contact_information_i18n', 'other_name', 'other_name_i18n', 'event',
        'event_i18n', 'relation', 'relation_i18n', 'note', 'note_i18n', 'property', 'property_i18n', 'object_term_relation',
        'digital_object', 'digital_object_metadata', 'physical_object', 'physical_object_i18n', 'function_object',
        'function_object_i18n', 'ric_place', 'ric_place_i18n', 'ric_activity', 'ric_activity_i18n', 'ric_rule',
        'ric_rule_i18n', 'ric_instantiation', 'ric_instantiation_i18n', 'ric_relation_meta', 'ric_occupation', 'mandate',
        'finding_aid', 'premis_object', 'rights', 'rights_i18n', 'granted_right', 'library_item', 'museum_object',
        'gallery_artwork', 'dam_asset',
    ];

    /** Vocabularies and display settings, copied whole: they describe nobody. */
    public const WHOLE = [
        'taxonomy', 'taxonomy_i18n', 'term', 'term_i18n', 'ahg_dropdown', 'ahg_dropdown_column_map', 'display_object_config',
        'atom_plugin', 'static_page', 'static_page_i18n', 'menu', 'menu_i18n', 'keymap',
        // The service's own tables, which only ever lived in Heratio's database by accident of hosting.
        'openric_usage', 'openric_question', 'openric_key_request', 'openric_open_write', 'openric_audit_log',
    ];

    /** Columns that name an object; a row is left behind when any of them names one that is. */
    private const LINKS = ['id', 'object_id', 'subject_id', 'record_id', 'actor_id', 'information_object_id',
        'relation_id', 'event_id', 'source_id', 'target_id', 'entity_id', 'parent_id'];

    public function handle(): int
    {
        $tables = array_values(array_filter(self::TABLES, fn ($t) => Schema::hasTable($t)));
        $out = fopen($this->argument('file'), 'w');
        fwrite($out, '-- OpenRiC reference service, exported from Heratio for the split on '.now()->toIso8601String()."\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\nSET UNIQUE_CHECKS = 0;\n\n");
        foreach ($tables as $t) {
            $create = (array) DB::selectOne("SHOW CREATE TABLE `$t`");
            fwrite($out, "DROP TABLE IF EXISTS `$t`;\n".preg_replace('/ AUTO_INCREMENT=\d+/', '', end($create)).";\n\n");
        }

        $left = $this->leftBehind();
        $this->info(count($left).' objects left behind (unpublished, users, donors, rights holders)');
        foreach ($tables as $t) {
            if (! in_array($t, self::CONTENT, true) && ! in_array($t, self::WHOLE, true)) {
                continue;
            }
            // Generated columns are computed by the database and refuse a value.
            $cols = collect(DB::select('SELECT column_name AS c FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? AND extra NOT LIKE ? ORDER BY ordinal_position', [$t, '%GENERATED%']))->pluck('c')->all();
            $links = in_array($t, self::CONTENT, true) ? array_values(array_intersect(self::LINKS, $cols)) : [];
            $kept = 0;
            $buffer = [];
            foreach (DB::table($t)->select($cols)->cursor() as $row) {
                $row = (array) $row;
                foreach ($links as $c) {
                    if ($row[$c] !== null && isset($left[(int) $row[$c]])) {
                        continue 2;
                    }
                }
                $buffer[] = '('.implode(',', array_map(fn ($v) => $v === null ? 'NULL' : DB::getPdo()->quote((string) $v), $row)).')';
                $kept++;
                if (count($buffer) === 200) {
                    $this->flush($out, $t, $cols, $buffer);
                }
            }
            $this->flush($out, $t, $cols, $buffer);
            $this->line(sprintf('%-28s %6d rows', $t, $kept));
        }
        fwrite($out, "SET FOREIGN_KEY_CHECKS = 1;\nSET UNIQUE_CHECKS = 1;\n");
        fclose($out);

        return self::SUCCESS;
    }

    /** Object ids that stay in Heratio: what a visitor may not see today, and what hangs off it. The user, donor and rights-holder
     * tables are never copied (logins and contacts stay behind); the names the service already serves as agents come along. */
    private function leftBehind(): array
    {
        $left = Visibility::hiddenIds();
        unset($left[Visibility::ROOT_ID], $left[Visibility::REPOSITORY_ROOT_ID]); // the trees' anchors, hidden but needed
        // Relations and events are objects too: one that touches something left behind is left behind with it.
        do {
            $before = count($left);
            foreach (['relation' => ['subject_id', 'object_id'], 'event' => ['object_id', 'actor_id']] as $t => $cols) {
                foreach (DB::table($t)->get(array_merge(['id'], $cols)) as $r) {
                    foreach ($cols as $c) {
                        if ($r->$c !== null && isset($left[(int) $r->$c])) {
                            $left[(int) $r->id] = true;
                        }
                    }
                }
            }
        } while (count($left) !== $before);

        return $left;
    }

    private function flush(mixed $out, string $table, array $cols, array &$buffer): void
    {
        if ($buffer) {
            fwrite($out, "INSERT INTO `$table` (`".implode('`,`', $cols).'`) VALUES '.implode(",\n", $buffer).";\n");
            $buffer = [];
        }
    }
}
