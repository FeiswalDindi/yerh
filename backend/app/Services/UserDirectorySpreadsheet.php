<?php

namespace App\Services;

use RuntimeException;
use Throwable;
use ZipArchive;

final class UserDirectorySpreadsheet
{
    public const CONTENT_TYPE = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

    private const COLUMNS = [
        'Name' => 30, 'Email' => 44, 'Role' => 25, 'Institution' => 30, 'Location' => 22,
        'Gender' => 18, 'Age range' => 15,
        'Account status' => 18, 'Email verified' => 17, 'Google linked' => 17,
        'Moodle linked' => 17, 'Joined (UTC)' => 24,
    ];

    public function create(iterable $users): string
    {
        $file = tempnam(sys_get_temp_dir(), 'yerh-users-');
        if ($file === false) {
            throw new RuntimeException('Could not create the user export.');
        }

        try {
            $zip = new ZipArchive;
            if ($zip->open($file, ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not open the user export.');
            }
            $types = 'http://schemas.openxmlformats.org/package/2006/content-types';
            $packageRels = 'http://schemas.openxmlformats.org/package/2006/relationships';
            $documentRels = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
            $sheetNs = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
            $xml = '<?xml version="1.0" encoding="UTF-8"?>';
            $parts = [
                '[Content_Types].xml' => "<Types xmlns=\"$types\">"
                    .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
                    .'<Default Extension="xml" ContentType="application/xml"/>'
                    .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
                    .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
                    .'</Types>',
                '_rels/.rels' => "<Relationships xmlns=\"$packageRels\"><Relationship Id=\"rId1\" Type=\"$documentRels/officeDocument\" Target=\"xl/workbook.xml\"/></Relationships>",
                'xl/workbook.xml' => "<workbook xmlns=\"$sheetNs\" xmlns:r=\"$documentRels\">"
                    .'<bookViews><workbookView/></bookViews><sheets><sheet name="Users" sheetId="1" r:id="rId1"/></sheets></workbook>',
                'xl/_rels/workbook.xml.rels' => "<Relationships xmlns=\"$packageRels\"><Relationship Id=\"rId1\" Type=\"$documentRels/worksheet\" Target=\"worksheets/sheet1.xml\"/></Relationships>",
                'xl/worksheets/sheet1.xml' => $this->worksheet($users, $sheetNs),
            ];
            foreach ($parts as $path => $part) {
                if (! $zip->addFromString($path, $xml.$part)) {
                    throw new RuntimeException('Could not write the user export.');
                }
            }
            if (! $zip->close()) {
                throw new RuntimeException('Could not save the user export.');
            }

            return $file;
        } catch (Throwable $error) {
            unset($zip);
            unlink($file);

            throw $error;
        }
    }

    private function worksheet(iterable $users, string $namespace): string
    {
        $columns = '';
        foreach (array_values(self::COLUMNS) as $index => $width) {
            $position = $index + 1;
            $columns .= "<col min=\"$position\" max=\"$position\" width=\"$width\" customWidth=\"1\"/>";
        }

        $row = 1;
        $data = $this->row($row, array_keys(self::COLUMNS));
        foreach ($users as $user) {
            $gender = match ($user['gender'] ?? '') {
                'female' => 'Female',
                'male' => 'Male',
                'non_binary' => 'Non-binary',
                'prefer_not_to_say' => 'Prefer not to say',
                default => '',
            };
            $ageRange = match ($user['age_range'] ?? '') {
                'under_18' => 'Under 18',
                '18_24' => '18-24',
                '25_34' => '25-34',
                '35_44' => '35-44',
                '45_plus' => '45+',
                default => '',
            };
            $data .= $this->row(++$row, [
                $user['name'], $user['email'], $user['role'], $user['institution_name'] ?? 'Independent',
                $user['location'] ?? '', $gender, $ageRange, $user['suspended_at'] ? 'Suspended' : 'Active',
                $user['email_verified_at'] ? 'Yes' : 'No', $user['google_connected'] ? 'Yes' : 'No',
                $user['moodle_linked'] ? 'Yes' : 'No', $user['created_at'] ?? '',
            ]);
        }

        return "<worksheet xmlns=\"$namespace\"><sheetViews><sheetView workbookViewId=\"0\">"
            .'<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>'
            .'</sheetView></sheetViews>'
            ."<cols>$columns</cols><sheetData>$data</sheetData><autoFilter ref=\"A1:L$row\"/></worksheet>";
    }

    private function row(int $number, array $values): string
    {
        $cells = '';
        foreach ($values as $index => $value) {
            $reference = chr(ord('A') + $index).$number;
            // Inline strings keep user-provided text from being interpreted as Excel formulas.
            $text = htmlspecialchars((string) $value, ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8');
            $cells .= "<c r=\"$reference\" t=\"inlineStr\"><is><t xml:space=\"preserve\">$text</t></is></c>";
        }

        return "<row r=\"$number\">$cells</row>";
    }
}
