<div style="padding: 1em;">
    <p><?= _("Für Datenfelder vom Typ <strong>Datum / Unix-Zeitstempel</strong> stehen folgende Suchoperatoren zur Verfügung:") ?></p>

    <table class="default">
        <thead>
            <tr>
                <th><?= _("Eingabe") ?></th>
                <th><?= _("Bedeutung") ?></th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td><code>07.05.2026</code>&nbsp;/&nbsp;<code>2026-05-07</code></td>
                <td><?= _("Exakt dieser Tag (00:00–23:59)") ?></td>
            </tr>
            <tr>
                <td><code>05.2026</code>&nbsp;/&nbsp;<code>2026-05</code></td>
                <td><?= _("Ganzer Monat") ?></td>
            </tr>
            <tr>
                <td><code>2026</code></td>
                <td><?= _("Ganzes Jahr") ?></td>
            </tr>
            <tr>
                <td>
                    <code>!=07.05.2026</code>&nbsp;/&nbsp;<code>!07.05.2026</code>&nbsp;/&nbsp;<code>&lt;&gt;07.05.2026</code><br>
                    <code>!=05.2026</code>&nbsp;/&nbsp;<code>&lt;&gt;2026-05</code><br>
                    <code>!=2026</code>&nbsp;/&nbsp;<code>&lt;&gt;2026</code>
                </td>
                <td><?= _("Ungleich (Tag / Monat / Jahr)") ?></td>
            </tr>
            <tr>
                <td><code>1746650000..1746736399</code></td>
                <td><?= _("Timestamp-Bereich (von..bis)") ?></td>
            </tr>
            <tr>
                <td><code>&gt;1746650000</code>&nbsp;&nbsp;<code>&gt;=1746650000</code><br><code>&lt;1746650000</code>&nbsp;&nbsp;<code>&lt;=1746650000</code></td>
                <td><?= _("Vergleichsoperatoren auf Timestamps") ?></td>
            </tr>
            <tr>
                <td><code>!=1746650000</code>&nbsp;/&nbsp;<code>!1746650000</code>&nbsp;/&nbsp;<code>&lt;&gt;1746650000</code></td>
                <td><?= _("Ungleich (exakter Timestamp)") ?></td>
            </tr>
        </tbody>
    </table>

    <p style="margin-top: 1em; color: #666; font-size: 0.9em;">
        <?= _("Felder ohne Datum-Inhalt werden bei diesen Operatoren als nicht übereinstimmend gewertet.") ?>
    </p>
</div>
