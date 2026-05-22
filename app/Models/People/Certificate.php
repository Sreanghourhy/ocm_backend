<?php

namespace App\Models\People;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Certificate extends Model
{
    use HasFactory, SoftDeletes;

    protected $guarded = ['id'];
    public function people()
    {
        return $this->belongsTo(\App\Models\People\People::class, 'people_id', 'id');
    }
    public function group()
    {
        return $this->belongsTo(\App\Models\People\CertificateGroup::class, 'certificate_group_id', 'id');
    }
    /**
     * Report
     */
    // khmer education labels
    public static function educationLevelLabelsKm(): array
    {
        return [
            'phd' => 'បណ្ឌិតជាន់ខ្ពស់',
            'doctorate' => 'បណ្ឌិត',
            'masters' => 'បរិញ្ញាបត្រជាន់ខ្ពស់',
            'bachelors' => 'បរិញ្ញាបត្រ',
            'associate' => 'បរិញ្ញាបត្ររង',
            'high_school' => 'វិទ្យាល័យ',
            'secondary' => 'អនុ',
            'primary_level' => 'បឋម',
        ];
    }

    public static function getEducationStatisticsByLevel(): array
    {
        $tierOrder = [
            'phd',
            'doctorate',
            'masters',
            'bachelors',
            'associate',
            'high_school',
            'secondary',
            'primary_level',
        ];
        $labels = self::educationLevelLabelsKm();

        $sql = '
            WITH officer_cert_rows AS (
                SELECT
                    o.id AS officer_id,
                    o.additional_officer_type,
                    cg.education_level,
                    cg.education_level_name,
                    cg.id AS certificate_group_id,
                    c."end" AS cert_end,
                    c.id AS cert_id,
                    CASE
                        WHEN cg.education_level_name = \'PhD\' THEN \'phd\'
                        WHEN cg.education_level_name = \'Doctorate\' THEN \'doctorate\'
                        WHEN cg.education_level_name = \'Master\' THEN \'masters\'
                        WHEN cg.education_level_name = \'Bachelor\' THEN \'bachelors\'
                        WHEN cg.education_level_name = \'Associate\' THEN \'associate\'
                        WHEN cg.education_level_name = \'High School\' THEN \'high_school\'
                        WHEN cg.education_level_name = \'Secondary\' THEN \'secondary\'
                        WHEN cg.education_level_name = \'Primary\' THEN \'primary_level\'
                        WHEN cg.id = 7 THEN \'doctorate\'
                        WHEN cg.id = 6 THEN \'masters\'
                        WHEN cg.id = 5 THEN \'bachelors\'
                        WHEN cg.id IN (4, 8) THEN \'associate\'
                        WHEN cg.id IN (9, 10, 11, 12) THEN \'associate\'
                        WHEN cg.id = 3 THEN \'high_school\'
                        WHEN cg.id = 2 THEN \'secondary\'
                        WHEN cg.id = 1 THEN \'primary_level\'
                        WHEN cg.education_level_name = \'skill\' THEN \'associate\'
                        WHEN cg.education_level_name = \'general_knowledge\' THEN \'secondary\'
                        WHEN cg.education_level_name = \'additional\' THEN \'associate\'
                        ELSE NULL
                    END AS mapped_tier,
                    COALESCE(
                        CASE cg.education_level_name
                            WHEN \'PhD\' THEN 120
                            WHEN \'Doctorate\' THEN 119
                            WHEN \'Master\' THEN 118
                            WHEN \'Bachelor\' THEN 117
                            WHEN \'Associate\' THEN 116
                            WHEN \'High School\' THEN 115
                            WHEN \'Secondary\' THEN 114
                            WHEN \'Primary\' THEN 113
                        END,
                        CASE cg.id
                            WHEN 7 THEN 119
                            WHEN 6 THEN 118
                            WHEN 5 THEN 117
                            WHEN 4 THEN 116
                            WHEN 8 THEN 116
                            WHEN 3 THEN 115
                            WHEN 2 THEN 114
                            WHEN 1 THEN 113
                            WHEN 9 THEN 116
                            WHEN 10 THEN 116
                            WHEN 11 THEN 116
                            WHEN 12 THEN 116
                        END,
                        CASE cg.education_level_name
                            WHEN \'skill\' THEN 116
                            WHEN \'general_knowledge\' THEN 114
                            WHEN \'additional\' THEN 116
                        END,
                        0
                    ) AS education_rank
                FROM officers o
                INNER JOIN people p ON o.people_id = p.id
                LEFT JOIN certificates c ON p.id = c.people_id AND c.deleted_at IS NULL
                LEFT JOIN certificate_groups cg ON c.certificate_group_id = cg.id AND cg.deleted_at IS NULL
                WHERE o.deleted_at IS NULL
            ),
            officer_highest_education AS (
                SELECT
                    officer_id,
                    additional_officer_type,
                    education_level_name,
                    mapped_tier,
                    ROW_NUMBER() OVER (
                        PARTITION BY officer_id
                        ORDER BY education_rank DESC NULLS LAST,
                            cert_end DESC NULLS LAST,
                            cert_id DESC NULLS LAST
                    ) AS rn
                FROM officer_cert_rows
            ),
            winners AS (
                SELECT
                    mapped_tier AS stat_bucket,
                    CASE
                        WHEN NULLIF(trim(COALESCE(additional_officer_type, \'\')), \'\') IS NULL THEN \'Not Specified\'
                        ELSE trim(additional_officer_type)
                    END AS officer_type_key
                FROM officer_highest_education
                WHERE rn = 1
                    AND mapped_tier IS NOT NULL
            )
            SELECT stat_bucket, officer_type_key, COUNT(*) AS cnt
            FROM winners
            GROUP BY stat_bucket, officer_type_key
        ';

        $rows = DB::select($sql);

        /** @var array<string,array<string,int>> $matrix */
        $matrix = [];
        foreach ($rows as $row) {
            $bucket = (string)$row->stat_bucket;
            $ot = (string)$row->officer_type_key;
            $matrix[$bucket][$ot] = (int)$row->cnt;
        }

        $buildTierPayload = static function (
            string $tier,
            string $labelKm,
            array $matrixSlice
        ): array {
            $byType = [];
            foreach ($matrixSlice as $officerType => $count) {
                if ($count > 0) {
                    $byType[] = [
                        'officer_type' => $officerType,
                        'count' => $count,
                    ];
                }
            }

            usort($byType, static function ($a, $b) {
                return $b['count'] <=> $a['count'];
            });

            return [
                'tier' => $tier,
                'label' => $labelKm,
                'total_officers' => array_sum($matrixSlice),
                'by_officer_type' => $byType,
            ];
        };

        $education_levels = [];
        foreach ($tierOrder as $tier) {
            $education_levels[] = $buildTierPayload(
                $tier,
                $labels[$tier],
                $matrix[$tier] ?? []
            );
        }

        $tierGrand = 0;
        foreach ($education_levels as $item) {
            $tierGrand += $item['total_officers'];
        }

        return [
            'education_levels' => $education_levels,
            'labels' => $labels,
            'totals' => [
                'education_level_officers' => $tierGrand,
            ],
        ];
    }

    // Get detailed education report with certificate groups
    public static function getDetailedEducationWithGroups()
    {
        return DB::select("
            SELECT
                o.id as officer_id,
                CONCAT(p.firstname, ' ', p.lastname) as officer_name,
                o.code,
                o.additional_officer_type,
                c.id as certificate_id,
                cg.name as certificate_group_name,
                cg.education_level,
                cg.education_level_name,
                c.field_name as specific_field,
                c.start as start_date,
                c.\"end\" as end_date,
                c.location,
                c.place_name as institution,
                c.certificate_note,
                CASE
                    WHEN cg.education_level_name = 'PhD' THEN 10
                    WHEN cg.education_level_name = 'Doctorate' THEN 9
                    WHEN cg.education_level_name = 'Master' THEN 8
                    WHEN cg.education_level_name = 'Bachelor' THEN 7
                    WHEN cg.education_level_name = 'Associate' THEN 6
                    WHEN cg.education_level_name = 'High School' THEN 5
                    WHEN cg.education_level_name = 'Secondary' THEN 4
                    WHEN cg.education_level_name = 'Primary' THEN 3
                    ELSE 1
                END as education_level_rank
            FROM officers o
            INNER JOIN people p ON o.people_id = p.id
            INNER JOIN certificates c ON p.id = c.people_id AND c.deleted_at IS NULL
            INNER JOIN certificate_groups cg ON c.certificate_group_id = cg.id AND cg.deleted_at IS NULL
            WHERE o.deleted_at IS NULL
            ORDER BY officer_name, education_level_rank DESC, c.\"end\" DESC
        ");
    }

    // Get education summary by certificate group
    public static function getEducationSummaryByGroup()
    {
        // return DB::select("
        //     SELECT
        //         cg.name as certificate_group,
        //         cg.education_level,
        //         cg.education_level_name,
        //         COUNT(DISTINCT c.id) as total_certificates_awarded,
        //         COUNT(DISTINCT o.id) as total_officers,
        //         MIN(c.start) as earliest_certificate,
        //         MAX(c.\"end\") as latest_certificate,
        //         STRING_AGG(DISTINCT c.field_name, ', ' LIMIT 10) as fields_of_study
        //     FROM certificates c
        //     INNER JOIN certificate_groups cg ON c.certificate_group_id = cg.id AND cg.deleted_at IS NULL
        //     INNER JOIN people p ON c.people_id = p.id
        //     INNER JOIN officers o ON p.id = o.people_id
        //     WHERE c.deleted_at IS NULL
        //         AND o.deleted_at IS NULL
        //     GROUP BY cg.name, cg.education_level, cg.education_level_name
        //     ORDER BY
        //         CASE
        //             WHEN cg.education_level_name = 'PhD' THEN 1
        //             WHEN cg.education_level_name = 'Doctorate' THEN 2
        //             WHEN cg.education_level_name = 'Master' THEN 3
        //             WHEN cg.education_level_name = 'Bachelor' THEN 4
        //             WHEN cg.education_level_name = 'Associate' THEN 5
        //             WHEN cg.education_level_name = 'High School' THEN 6
        //             WHEN cg.education_level_name = 'Secondary' THEN 7
        //             WHEN cg.education_level_name = 'Primary' THEN 8
        //             ELSE 9
        //         END
        // ");
        return DB::select("
        SELECT
            cg.name as certificate_group,
            cg.education_level,
            cg.education_level_name,
            COUNT(DISTINCT c.id) as total_certificates_awarded,
            COUNT(DISTINCT o.id) as total_officers,
            MIN(c.start) as earliest_certificate,
            MAX(c.\"end\") as latest_certificate,
            ARRAY_TO_STRING(
                (ARRAY_AGG(DISTINCT c.field_name ORDER BY c.field_name))[1:10],
                ', '
            ) as fields_of_study
        FROM certificates c
        INNER JOIN certificate_groups cg ON c.certificate_group_id = cg.id AND cg.deleted_at IS NULL
        INNER JOIN people p ON c.people_id = p.id
        INNER JOIN officers o ON p.id = o.people_id
        WHERE c.deleted_at IS NULL
            AND o.deleted_at IS NULL
        GROUP BY cg.name, cg.education_level, cg.education_level_name
        ORDER BY
            CASE
                WHEN cg.education_level = 'PhD' THEN 1
                WHEN cg.education_level = 'Doctorate' THEN 2
                WHEN cg.education_level = 'Master' THEN 3
                WHEN cg.education_level = 'Bachelor' THEN 4
                WHEN cg.education_level = 'Associate' THEN 5
                WHEN cg.education_level = 'High School' THEN 6
                WHEN cg.education_level = 'Secondary' THEN 7
                WHEN cg.education_level = 'Primary' THEN 8
                ELSE 9
            END
        ");
    }

    // Get officers by specific education level
    public static function getOfficersByEducationLevel($educationLevel)
    {
        return DB::select("
            SELECT DISTINCT
                o.id,
                CONCAT(p.firstname, ' ', p.lastname) as officer_name,
                o.code,
                o.additional_officer_type,
                STRING_AGG(
                    CONCAT(cg.name, ' (', c.\"end\", ')'),
                    ', ' ORDER BY c.\"end\" DESC
                ) as certificates,
                MAX(c.\"end\") as latest_certificate_date
            FROM officers o
            INNER JOIN people p ON o.people_id = p.id
            INNER JOIN certificates c ON p.id = c.people_id AND c.deleted_at IS NULL
            INNER JOIN certificate_groups cg ON c.certificate_group_id = cg.id AND cg.deleted_at IS NULL
            WHERE o.deleted_at IS NULL
                AND cg.education_level_name = :education_level_name
            GROUP BY o.id, p.firstname, p.lastname, o.code, o.additional_officer_type
            ORDER BY latest_certificate_date DESC
        ", ['education_level_name' => $educationLevel]);
    }

    // Get education progression for each officer (career path in education)
    public static function getOfficerEducationProgression()
    {
        return DB::select("
            WITH officer_education_timeline AS (
                SELECT
                    o.id as officer_id,
                    CONCAT(p.firstname, ' ', p.lastname) as officer_name,
                    cg.education_level_name,
                    cg.name as certificate_name,
                    c.\"end\" as completion_date,
                    ROW_NUMBER() OVER (
                        PARTITION BY o.id
                        ORDER BY
                            CASE
                                WHEN cg.education_level_name = 'Primary' THEN 1
                                WHEN cg.education_level_name = 'Secondary' THEN 2
                                WHEN cg.education_level_name = 'High School' THEN 3
                                WHEN cg.education_level_name = 'Associate' THEN 4
                                WHEN cg.education_level_name = 'Bachelor' THEN 5
                                WHEN cg.education_level_name = 'Master' THEN 6
                                WHEN cg.education_level_name = 'Doctorate' THEN 7
                                WHEN cg.education_level_name = 'PhD' THEN 8
                                ELSE 9
                            END,
                            c.\"end\"
                    ) as step
                FROM officers o
                INNER JOIN people p ON o.people_id = p.id
                INNER JOIN certificates c ON p.id = c.people_id AND c.deleted_at IS NULL
                INNER JOIN certificate_groups cg ON c.certificate_group_id = cg.id AND cg.deleted_at IS NULL
                WHERE o.deleted_at IS NULL
            )
            SELECT
                officer_id,
                officer_name,
                STRING_AGG(
                    CONCAT(education_level_name, ': ', certificate_name, ' (', completion_date, ')'),
                    ' → ' ORDER BY step
                ) as education_journey,
                MAX(step) as total_steps_completed,
                MAX(completion_date) as latest_education
            FROM officer_education_timeline
            GROUP BY officer_id, officer_name
            ORDER BY total_steps_completed DESC, latest_education DESC
        ");
    }
}
