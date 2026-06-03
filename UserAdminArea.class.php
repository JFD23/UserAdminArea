<?php

require_once __DIR__."/lib/SQLQuery.class.php";
require_once __DIR__."/lib/UserExportData.php";
require_once __DIR__.'/lib/SuperDatafieldAccess.php';
require_once __DIR__.'/lib/UserAdminAreaHull.php';

class UserAdminArea extends StudIPPlugin implements SystemPlugin
{
    /**
     * Tries to interpret a search value as timestamp filter syntax.
     *
     * Supported patterns:
     * - dd.mm.yyyy / yyyy-mm-dd       => whole day range
     * - mm.yyyy / yyyy-mm             => whole month range
     * - yyyy (4-digit year)           => whole year range
     * - !=dd.mm.yyyy / !dd.mm.yyyy / <>dd.mm.yyyy => outside day range
     * - !=mm.yyyy / <>mm.yyyy         => outside month range
     * - !=yyyy / <>yyyy               => outside year range
     * - 1234567890..1234567999        => numeric timestamp range
     * - !=1234567890 / !... / <>...   => not-equal timestamp
     * - >1234567890, >=..., <..., <=... => comparison operators
     *
     * Returns null when value should be handled as exact string.
     */
    private static function parseTimestampSearch(string $value): ?array
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        // --- numeric range: 1234..5678 ---
        if (preg_match('/^(\d{9,})\s*\.\.\s*(\d{9,})$/', $value, $match)) {
            $from = (int) $match[1];
            $to   = (int) $match[2];
            if ($from > $to) {
                [$from, $to] = [$to, $from];
            }
            return ['kind' => 'between', 'from' => $from, 'to' => $to];
        }

        // --- comparison operators on raw timestamps ---
        if (preg_match('/^(<=|>=|<|>)\s*(\d{9,})$/', $value, $match)) {
            return ['kind' => 'compare', 'op' => $match[1], 'value' => (int) $match[2]];
        }

        // --- not-equal on raw timestamps: !=, !, <> ---
        if (preg_match('/^(?:!=|<>|!)\s*(\d{9,})$/', $value, $match)) {
            return ['kind' => 'compare', 'op' => '!=', 'value' => (int) $match[1]];
        }

        // --- detect negation prefix for date strings: !=, !, <> ---
        $is_negated_date = false;
        if (preg_match('/^(?:!=|<>|!)\s*(.+)$/', $value, $match)) {
            $is_negated_date = true;
            $value = trim($match[1]);
        }

        // --- whole year: yyyy ---
        if (preg_match('/^(\d{4})$/', $value, $match)) {
            $year = (int) $match[1];
            if ($year >= 1970 && $year <= 2100) {
                $from = (new \DateTimeImmutable("$year-01-01 00:00:00"))->getTimestamp();
                $to   = (new \DateTimeImmutable("$year-12-31 23:59:59"))->getTimestamp();
                return ['kind' => $is_negated_date ? 'outside' : 'between', 'from' => $from, 'to' => $to];
            }
        }

        // --- whole month: mm.yyyy or yyyy-mm ---
        $month_day = \DateTimeImmutable::createFromFormat('!m.Y', $value)
            ?: \DateTimeImmutable::createFromFormat('!Y-m', $value);
        if ($month_day !== false) {
            $from = $month_day->getTimestamp();
            $last = (int) $month_day->format('t');
            $to   = $month_day->modify("+$last days")->modify('-1 second')->getTimestamp();
            return ['kind' => $is_negated_date ? 'outside' : 'between', 'from' => $from, 'to' => $to];
        }

        // --- whole day: dd.mm.yyyy or yyyy-mm-dd ---
        $day = \DateTimeImmutable::createFromFormat('!d.m.Y', $value)
            ?: \DateTimeImmutable::createFromFormat('!Y-m-d', $value);
        if ($day !== false) {
            $start = $day->getTimestamp();
            return [
                'kind' => $is_negated_date ? 'outside' : 'between',
                'from' => $start,
                'to'   => $start + 86399,
            ];
        }

        return null;
    }

    public function __construct()
    {
        parent::__construct();
        if ($GLOBALS['perm']->have_perm("root")) {
            $nav = new Navigation(_("Mehrere Nutzer"), PluginEngine::getURL($this, array(), "user/overview"));
            Navigation::insertItem("/admin/user/admin", $nav, "user_domains");
        } elseif($GLOBALS['perm']->have_perm("admin") || RolePersistence::isAssignedRole(User::findCurrent()->id, 'UserAdminArea_Readonly')) {
            $nav = new Navigation(_("Nutzerverwaltung"), PluginEngine::getURL($this, array(), "user/overview"));
            $nav->setImage(Icon::create('person', Icon::ROLE_CLICKABLE));
            $nav->setDescription(_('Bearbeiten und Export von Nutzern'));
            Navigation::addItem("/contents/useradminarea", $nav);
        }
    }

    static public function getUsersQuery()
    {
        $query = \UserAdmin\SQLQuery::table("auth_user_md5")
            ->join('user_info', "user_info.user_id = auth_user_md5.user_id", "LEFT JOIN")
            ->select([
                'title_front' => 'user_info.title_front',
                'title_rear' => 'user_info.title_rear',
                'preferred_language' => 'user_info.preferred_language',
                'geschlecht' => 'user_info.geschlecht'
            ])
            ->groupBy("auth_user_md5.user_id")
            ->orderBy('auth_user_md5.Nachname , auth_user_md5.Vorname ASC');
        if ($GLOBALS['user']->cfg->ADMIN_USER_SEARCHTEXT) {
            $query->where("searchtext","CONCAT_WS(auth_user_md5.Vorname, auth_user_md5.Nachname, auth_user_md5.Email) LIKE :searchtext", array(
                'searchtext' => "%".$GLOBALS['user']->cfg->ADMIN_USER_SEARCHTEXT."%"
            ));
        }
        if ($GLOBALS['user']->cfg->ADMIN_USER_INSTITUTE) {
            $query->join("user_inst", "user_inst.user_id = auth_user_md5.user_id", "INNER JOIN");
            $query->where("institute_id","user_inst.Institut_id = :institut_id", array(
                'institut_id' => $GLOBALS['user']->cfg->ADMIN_USER_INSTITUTE
            ));
        }
        if($GLOBALS['user']->cfg->ADMIN_USER_FACH) {
            $query->join("user_studiengang", "user_studiengang.user_id = auth_user_md5.user_id", "INNER JOIN");
            $query->where("fach_id","user_studiengang.fach_id = :fach_id", array(
                'fach_id' => $GLOBALS['user']->cfg->ADMIN_USER_FACH
            ));
        }
        if($GLOBALS['user']->cfg->ADMIN_USER_ABSCHLUSS) {
            $query->join("user_studiengang", "user_studiengang.user_id = auth_user_md5.user_id", "INNER JOIN");
            $query->where("abschluss_id","user_studiengang.abschluss_id = :abschluss_id", array(
                'abschluss_id' => $GLOBALS['user']->cfg->ADMIN_USER_ABSCHLUSS
            ));
        }
        if ($GLOBALS['user']->cfg->ADMIN_USER_FACHSEMESTER && $GLOBALS['user']->cfg->ADMIN_USER_FACHSEMESTER !== 'all') {
            $query->join("user_studiengang", "user_studiengang.user_id = auth_user_md5.user_id", "INNER JOIN");
            $query->where("fachsemester","user_studiengang.semester = :fachsemester", array(
                'fachsemester' => $GLOBALS['user']->cfg->ADMIN_USER_FACHSEMESTER
            ));
        }
        if ($GLOBALS['user']->cfg->ADMIN_USER_LOCKED) {
            if (in_array($GLOBALS['user']->cfg->ADMIN_USER_LOCKED, ['locked', 'unlocked'])) {
                $query->where("locked", "auth_user_md5.locked = :locked", array(
                    'locked' => $GLOBALS['user']->cfg->ADMIN_USER_LOCKED === "locked" ? 1 : 0
                ));
            }
            if (in_array($GLOBALS['user']->cfg->ADMIN_USER_LOCKED, ['expired', 'locked_and_expired'])) {
                $query->join(
                    'expire_date',
                    'config_values', "`expire_date`.`range_id` = `auth_user_md5`.`user_id` AND `expire_date`.`field` = 'EXPIRATION_DATE'",
                    'LEFT JOIN'
                );
                if ($GLOBALS['user']->cfg->ADMIN_USER_LOCKED === 'expired') {
                    $query->where("expired", "`expire_date`.`value` < UNIX_TIMESTAMP()");
                } else {
                    $query->where("expired", "(`expire_date`.`value` < UNIX_TIMESTAMP()) OR (auth_user_md5.locked = :locked)", array(
                        'locked' => 1
                    ));
                }
            }
        }
        if ($GLOBALS['user']->cfg->ADMIN_USER_AUTH_PLUGIN) {
            $query->where("auth_plugin", "`auth_user_md5`.`auth_plugin` = :auth_plugin", [
                'auth_plugin' => $GLOBALS['user']->cfg->ADMIN_USER_AUTH_PLUGIN
            ]);
        }
        $status_config = $config = $GLOBALS['user']->cfg->ADMIN_USER_STATUS ? unserialize($GLOBALS['user']->cfg->ADMIN_USER_STATUS) : array();
        if (count($status_config)) {
            $system_status = array("user", "autor", "tutor", "dozent", "admin", "root");
            $plugin_roles = array_diff($status_config, $system_status);
            if (!count($plugin_roles)) {
                $query->where("system_role","auth_user_md5.perms IN (:status)", array(
                    'status' => $status_config
                ));
            } else {
                $query->join("roles_user", "roles_user.userid = auth_user_md5.user_id", "LEFT JOIN");
                $query->where("system_role", "(auth_user_md5.perms IN (:status) OR roles_user.roleid IN (:status))", array(
                    'status' => $status_config
                ));
            }
        }
        if ($GLOBALS['user']->cfg->ADMIN_USER_INACTIVITY > 0) {
            $query->join("user_online", "user_online.user_id = auth_user_md5.user_id", "LEFT JOIN");
            $query->where("inactive_days", "user_online.last_lifesign <= UNIX_TIMESTAMP() - :inactive_days * 86400", array(
                'inactive_days' => $GLOBALS['user']->cfg->ADMIN_USER_INACTIVITY
            ));
        }
        if ($GLOBALS['user']->cfg->ADMIN_USER_NEVER_ONLINE) {
            $query->where("never_online", "auth_user_md5.user_id NOT IN (SELECT user_id FROM user_online)");
        }
        if ($GLOBALS['user']->cfg->ADMIN_USER_DOMAIN) {
            if ($GLOBALS['user']->cfg->ADMIN_USER_DOMAIN === "USER_ADMIN_AREA_NULLDOMAIN") {
                $query->join("user_userdomains", "user_userdomains.user_id = auth_user_md5.user_id", "LEFT JOIN");
                $query->where("user_userdomains", "user_userdomains.userdomain_id IS NULL ");
            } else {
                $query->join("user_userdomains", "user_userdomains.user_id = auth_user_md5.user_id", "INNER JOIN");
                $query->where("user_userdomains", "user_userdomains.userdomain_id = :domain ", array('domain' => $GLOBALS['user']->cfg->ADMIN_USER_DOMAIN));
            }
        }
        foreach (DataField::getDataFields("user") as $datafield) {
            if (($GLOBALS['user']->cfg->getValue("ADMIN_USER_DATAFIELD_".$datafield->getId()) !== null) && ($GLOBALS['user']->cfg->getValue("ADMIN_USER_DATAFIELD_".$datafield->getId()) !== '')) {
                $value = $GLOBALS['user']->cfg->getValue("ADMIN_USER_DATAFIELD_".$datafield->getId());
                $query->join("de", "datafields_entries", "de.range_id = auth_user_md5.user_id", "LEFT JOIN");
                $filter = self::parseTimestampSearch((string) $value);

                if ($filter && $datafield['type'] !== 'bool') {
                    if ($filter['kind'] === 'between') {
                        $query->where(
                            "datafields_entries_".$datafield->getId(),
                            "((de.datafield_id = :datafield_".$datafield->getId()."_id)
                              AND
                              (
                                de.content = :datafield_".$datafield->getId()."_content
                                OR
                                (de.content REGEXP '^[0-9]{9,}$' AND CAST(de.content AS UNSIGNED) BETWEEN :datafield_".$datafield->getId()."_from AND :datafield_".$datafield->getId()."_to)
                              ))",
                            [
                                'datafield_'.$datafield->getId().'_id'      => $datafield->getId(),
                                'datafield_'.$datafield->getId().'_content' => $value,
                                'datafield_'.$datafield->getId().'_from'    => $filter['from'],
                                'datafield_'.$datafield->getId().'_to'      => $filter['to'],
                            ]
                        );
                    } elseif ($filter['kind'] === 'outside') {
                        $query->where(
                            "datafields_entries_".$datafield->getId(),
                            "((de.datafield_id = :datafield_".$datafield->getId()."_id)
                              AND de.content REGEXP '^[0-9]{9,}$'
                              AND (CAST(de.content AS UNSIGNED) < :datafield_".$datafield->getId()."_from OR CAST(de.content AS UNSIGNED) > :datafield_".$datafield->getId()."_to))",
                            [
                                'datafield_'.$datafield->getId().'_id'      => $datafield->getId(),
                                'datafield_'.$datafield->getId().'_from'    => $filter['from'],
                                'datafield_'.$datafield->getId().'_to'      => $filter['to'],
                            ]
                        );
                    } else {
                        $query->where(
                            "datafields_entries_".$datafield->getId(),
                            "((de.datafield_id = :datafield_".$datafield->getId()."_id)
                              AND de.content REGEXP '^[0-9]{9,}$'
                              AND CAST(de.content AS UNSIGNED) " . $filter['op'] . " :datafield_".$datafield->getId()."_cmp)",
                            [
                                'datafield_'.$datafield->getId().'_id'  => $datafield->getId(),
                                'datafield_'.$datafield->getId().'_cmp' => $filter['value'],
                            ]
                        );
                    }
                } else {
                    $query->where(
                        "datafields_entries_".$datafield->getId(),
                        "(de.`content` = :datafield_".$datafield->getId()."_content AND de.datafield_id = :datafield_".$datafield->getId()."_id)",
                        [
                            'datafield_'.$datafield->getId().'_content' => $value,
                            'datafield_'.$datafield->getId().'_id'      => $datafield->getId()
                        ]
                    );
                }
            }
        }
        return $query;
    }

    static public function userMayEditUser($user_id)
    {
        if ($GLOBALS['perm']->have_perm('root')) {
            return true;
        } elseif ($GLOBALS['perm']->have_perm('admin')) {
            $statement = DBManager::get()->prepare("
                SELECT 1
                FROM user_inst AS a
                    INNER JOIN user_inst AS b ON (a.Institut_id = b.Institut_id AND b.inst_perms = 'admin')
                WHERE b.user_id = :me
                    AND a.user_id = :user_id
            ");
            $statement->execute([
                'me' => User::findCurrent()->id,
                'user_id' => $user_id
            ]);
            return (bool) $statement->fetch();
        }
        return false;
    }
}
