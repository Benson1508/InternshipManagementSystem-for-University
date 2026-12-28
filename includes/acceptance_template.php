<?php

if (!defined('BASE_PATH')) {
    require_once dirname(__DIR__) . '/config/config.php';
}

if (!function_exists('employerAcceptanceTemplateStoragePath')) {
    function employerAcceptanceTemplateStoragePath()
    {
        return BASE_PATH . '/uploads/employer_acceptance_templates';
    }
}

if (!function_exists('employerAcceptanceTemplatePath')) {
    function employerAcceptanceTemplatePath($employerId, $extension = 'docx')
    {
        $employerId = (int)$employerId;
        $extension = strtolower((string)$extension);
        if ($employerId <= 0 || !in_array($extension, ['docx', 'pdf'], true)) {
            throw new InvalidArgumentException('Invalid employer.');
        }

        return employerAcceptanceTemplateStoragePath()
            . '/employer_' . $employerId . '/acceptance_template.' . $extension;
    }
}

if (!function_exists('employerAcceptanceTemplateInfo')) {
    function employerAcceptanceTemplateInfo($employerId)
    {
        $docxPath = employerAcceptanceTemplatePath($employerId, 'docx');
        $pdfPath = employerAcceptanceTemplatePath($employerId, 'pdf');
        $docxExists = is_file($docxPath);
        $pdfExists = is_file($pdfPath);

        if (!$docxExists && !$pdfExists) {
            return null;
        }

        if ($docxExists && $pdfExists) {
            $extension = filemtime($pdfPath) > filemtime($docxPath) ? 'pdf' : 'docx';
        } else {
            $extension = $pdfExists ? 'pdf' : 'docx';
        }

        $path = $extension === 'pdf' ? $pdfPath : $docxPath;
        return [
            'path' => $path,
            'extension' => $extension,
            'readable' => is_readable($path),
        ];
    }
}

if (!function_exists('employerAcceptanceTemplatePdfPath')) {
    function employerAcceptanceTemplatePdfPath($applicationId)
    {
        $applicationId = (int)$applicationId;
        if ($applicationId <= 0) {
            throw new InvalidArgumentException('Invalid application.');
        }

        return employerAcceptanceTemplateStoragePath()
            . '/generated/application_' . $applicationId . '/acceptance_letter.pdf';
    }
}

if (!function_exists('acceptanceTemplateSupportedVariables')) {
    function acceptanceTemplateSupportedVariables()
    {
        return [
            'student_name',
            'current_date',
            'company_name',
            'opportunity_title',
            'student_number',
            'course',
            'company_address',
            'contact_name',
            'contact_email',
            'contact_phone',
            'work_location',
            'start_date',
            'end_date',
            'academic_year',
            'supervisor_name',
            'supervisor_email',
        ];
    }
}

if (!function_exists('acceptanceTemplateRequiredVariables')) {
    function acceptanceTemplateRequiredVariables()
    {
        return ['student_name', 'current_date', 'company_name', 'opportunity_title'];
    }
}

if (!function_exists('acceptanceTemplatePdfTkBinary')) {
    function acceptanceTemplatePdfTkBinary()
    {
        if (defined('PDFTK_BINARY') && trim((string)PDFTK_BINARY) !== '') {
            return trim((string)PDFTK_BINARY);
        }

        $configuredBinary = getenv('PDFTK_BINARY');
        return is_string($configuredBinary) && trim($configuredBinary) !== ''
            ? trim($configuredBinary)
            : 'pdftk';
    }
}

if (!function_exists('runAcceptanceTemplatePdfTk')) {
    function runAcceptanceTemplatePdfTk(array $arguments)
    {
        if (!function_exists('proc_open')) {
            throw new RuntimeException('PHP process execution is unavailable; PDF form fields cannot be populated.');
        }

        $command = array_merge([acceptanceTemplatePdfTkBinary()], array_map('strval', $arguments));
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];
        $process = @proc_open($command, $descriptors, $pipes, BASE_PATH, null, ['bypass_shell' => true]);
        if (!is_resource($process)) {
            throw new RuntimeException('PDFtk is not available. Install PDFtk Server or configure PDFTK_BINARY.');
        }

        fclose($pipes[0]);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $exitCode = proc_close($process);

        if ($exitCode !== 0) {
            $details = trim((string)$stderr);
            throw new RuntimeException(
                'PDFtk could not process the PDF template.'
                . ($details !== '' ? ' ' . $details : '')
            );
        }

        return (string)$stdout;
    }
}

if (!function_exists('acceptanceTemplatePdfTkAvailable')) {
    function acceptanceTemplatePdfTkAvailable()
    {
        try {
            runAcceptanceTemplatePdfTk(['--version']);
            return true;
        } catch (RuntimeException $exception) {
            return false;
        }
    }
}

if (!function_exists('validateAcceptanceTemplatePdf')) {
    function validateAcceptanceTemplatePdf($filePath)
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new InvalidArgumentException('Choose a readable PDF template file.');
        }
        if ((int)filesize($filePath) <= 0 || (int)filesize($filePath) > 5242880) {
            throw new InvalidArgumentException('The PDF template must be no larger than 5 MB.');
        }

        $handle = fopen($filePath, 'rb');
        $signature = $handle ? fread($handle, 5) : false;
        if (is_resource($handle)) {
            fclose($handle);
        }
        if ($signature !== '%PDF-') {
            throw new InvalidArgumentException('The uploaded file is not a valid PDF document.');
        }

        $fields = [];
        $pdfTkAvailable = acceptanceTemplatePdfTkAvailable();
        if ($pdfTkAvailable) {
            $fieldOutput = runAcceptanceTemplatePdfTk([$filePath, 'dump_data_fields_utf8']);
            $currentName = null;
            $currentType = null;
            foreach (preg_split('/\r\n|\n|\r/', $fieldOutput) as $line) {
                if (preg_match('/^FieldName:\s*(.*)$/', $line, $matches)) {
                    if ($currentName !== null) {
                        $fields[$currentName] = $currentType;
                    }
                    $currentName = trim($matches[1]);
                    $currentType = null;
                } elseif (preg_match('/^FieldType:\s*(.*)$/', $line, $matches) && $currentName !== null) {
                    $currentType = trim($matches[1]);
                } elseif (trim($line) === '---' && $currentName !== null) {
                    $fields[$currentName] = $currentType;
                    $currentName = null;
                    $currentType = null;
                }
            }
            if ($currentName !== null) {
                $fields[$currentName] = $currentType;
            }
        }

        $fillable = true;
        foreach (acceptanceTemplateRequiredVariables() as $requiredField) {
            if (($fields[$requiredField] ?? null) !== 'Text') {
                $fillable = false;
                break;
            }
        }

        return [
            'fields' => $fields,
            'fillable' => $pdfTkAvailable && $fillable,
            'pdf_tk_available' => $pdfTkAvailable,
        ];
    }
}

if (!function_exists('validateAcceptanceTemplateDocx')) {
    function validateAcceptanceTemplateDocx($filePath)
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('The PHP Zip extension is required to read DOCX templates.');
        }
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new InvalidArgumentException('Choose a readable DOCX template file.');
        }

        $archive = new ZipArchive();
        if ($archive->open($filePath) !== true) {
            throw new InvalidArgumentException('The uploaded file is not a valid DOCX document.');
        }

        try {
            if ($archive->locateName('word/document.xml') === false
                || $archive->locateName('[Content_Types].xml') === false) {
                throw new InvalidArgumentException('The uploaded file is not a valid DOCX document.');
            }
            if ($archive->numFiles > 200) {
                throw new InvalidArgumentException('The DOCX template contains too many embedded files.');
            }

            $uncompressedBytes = 0;
            for ($index = 0; $index < $archive->numFiles; $index++) {
                $entry = $archive->statIndex($index);
                if (!is_array($entry)) {
                    throw new InvalidArgumentException('The DOCX template contains an invalid archive entry.');
                }

                $uncompressedBytes += (int)($entry['size'] ?? 0);
                if ($uncompressedBytes > 26214400) {
                    throw new InvalidArgumentException('The DOCX template expands beyond the 25 MB limit.');
                }

                $entryName = strtolower((string)($entry['name'] ?? ''));
                if (strpos($entryName, 'word/media/') === 0
                    && preg_match('/\.(svg|emf|wmf)$/', $entryName)) {
                    throw new InvalidArgumentException('Use PNG or JPEG images instead of SVG or vector images in the template.');
                }
            }
        } finally {
            $archive->close();
        }

        $autoload = BASE_PATH . '/vendor/autoload.php';
        if (!is_file($autoload)) {
            throw new RuntimeException('Composer dependencies are missing.');
        }
        require_once $autoload;

        try {
            $processor = new \PhpOffice\PhpWord\TemplateProcessor($filePath);
            $processor->setMacroChars('{{', '}}');
            $variables = array_values(array_unique($processor->getVariables()));
        } catch (Throwable $exception) {
            throw new InvalidArgumentException('The DOCX template could not be read. Save it as a standard Word DOCX file and try again.', 0, $exception);
        }

        $missingVariables = array_diff(acceptanceTemplateRequiredVariables(), $variables);
        if ($missingVariables) {
            $missingPlaceholders = array_map(static function ($variable) {
                return '{{' . $variable . '}}';
            }, $missingVariables);
            throw new InvalidArgumentException(
                'The template must include these placeholders: ' . implode(', ', $missingPlaceholders) . '.'
            );
        }

        $unsupportedVariables = array_diff($variables, acceptanceTemplateSupportedVariables());
        if ($unsupportedVariables) {
            $unsupportedPlaceholders = array_map(static function ($variable) {
                return '{{' . $variable . '}}';
            }, $unsupportedVariables);
            throw new InvalidArgumentException(
                'Unsupported template placeholders: ' . implode(', ', $unsupportedPlaceholders) . '.'
            );
        }

        return $variables;
    }
}

if (!function_exists('saveEmployerAcceptanceTemplate')) {
    function saveEmployerAcceptanceTemplate($upload, $employerId)
    {
        if (!is_array($upload) || !isset($upload['error'], $upload['tmp_name'], $upload['name'], $upload['size'])) {
            throw new InvalidArgumentException('Choose a DOCX or PDF template to upload.');
        }
        if ((int)$upload['error'] !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('The template upload did not complete. Please try again.');
        }
        if (!is_uploaded_file($upload['tmp_name'])) {
            throw new InvalidArgumentException('The uploaded template could not be verified.');
        }
        if ((int)$upload['size'] <= 0 || (int)$upload['size'] > 5242880) {
            throw new InvalidArgumentException('The template must be no larger than 5 MB.');
        }
        $extension = strtolower(pathinfo((string)$upload['name'], PATHINFO_EXTENSION));
        if (!in_array($extension, ['docx', 'pdf'], true)) {
            throw new InvalidArgumentException('Upload a Microsoft Word DOCX or PDF file.');
        }

        if ($extension === 'docx') {
            validateAcceptanceTemplateDocx($upload['tmp_name']);
        } else {
            validateAcceptanceTemplatePdf($upload['tmp_name']);
        }

        $employerId = (int)$employerId;
        $targetPath = employerAcceptanceTemplatePath($employerId, $extension);
        $employerDirectory = dirname($targetPath);
        if (!is_dir($employerDirectory)
            && !mkdir($employerDirectory, 0750, true)
            && !is_dir($employerDirectory)) {
            throw new RuntimeException('The private template directory could not be created.');
        }

        if (!move_uploaded_file($upload['tmp_name'], $targetPath)) {
            throw new RuntimeException('The validated template could not be saved.');
        }

        $otherExtension = $extension === 'docx' ? 'pdf' : 'docx';
        $otherPath = employerAcceptanceTemplatePath($employerId, $otherExtension);
        if (is_file($otherPath) && !unlink($otherPath)) {
            error_log('Previous employer acceptance template could not be removed for employer #' . $employerId);
        }

        return $targetPath;
    }
}

if (!function_exists('savePrivateAcceptanceTemplatePdf')) {
    function savePrivateAcceptanceTemplatePdf($applicationId, $pdf)
    {
        if (strncmp($pdf, '%PDF-', 5) !== 0) {
            throw new RuntimeException('PDF processing did not produce a valid document.');
        }

        $targetPath = employerAcceptanceTemplatePdfPath($applicationId);
        $targetDirectory = dirname($targetPath);
        if (!is_dir($targetDirectory)
            && !mkdir($targetDirectory, 0750, true)
            && !is_dir($targetDirectory)) {
            throw new RuntimeException('The private PDF directory could not be created.');
        }

        $stagingPath = $targetPath . '.' . bin2hex(random_bytes(6)) . '.tmp';
        if (file_put_contents($stagingPath, $pdf, LOCK_EX) === false) {
            throw new RuntimeException('The generated PDF could not be saved.');
        }
        if (!rename($stagingPath, $targetPath)) {
            @unlink($stagingPath);
            throw new RuntimeException('The generated PDF could not be finalized.');
        }

        return ['success' => true, 'path' => $targetPath];
    }
}

if (!function_exists('buildAcceptanceTemplateXfdf')) {
    function buildAcceptanceTemplateXfdf(array $fields, array $values)
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<xfdf xmlns="http://ns.adobe.com/xfdf/" xml:space="preserve"><fields>';

        foreach ($fields as $fieldName => $fieldType) {
            if ($fieldType !== 'Text'
                || !in_array($fieldName, acceptanceTemplateSupportedVariables(), true)
                || !array_key_exists($fieldName, $values)) {
                continue;
            }

            $xml .= '<field name="' . htmlspecialchars($fieldName, ENT_QUOTES | ENT_XML1, 'UTF-8') . '">'
                . '<value>' . htmlspecialchars((string)$values[$fieldName], ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8') . '</value>'
                . '</field>';
        }

        return $xml . '</fields></xfdf>';
    }
}

if (!function_exists('generateEmployerAcceptanceTemplatePdf')) {
    function generateEmployerAcceptanceTemplatePdf($applicationId, $employerId)
    {
        $applicationId = (int)$applicationId;
        $employerId = (int)$employerId;
        if ($applicationId <= 0 || $employerId <= 0) {
            throw new InvalidArgumentException('Invalid application or employer.');
        }

        $template = employerAcceptanceTemplateInfo($employerId);
        if (!$template || empty($template['readable'])) {
            throw new RuntimeException('The company acceptance-letter template is unavailable.');
        }

        $application = dbFetchOne(
            "SELECT a.application_id, a.status,
                    s.full_name AS student_name, s.student_number, s.course,
                    o.title AS opportunity_title, o.academic_year, o.start_date, o.end_date,
                    o.location AS work_location, o.supervisor_name, o.supervisor_email,
                    e.employer_id, e.company_name, e.address AS company_address,
                    e.contact_name, e.contact_email, e.contact_phone
             FROM applications a
             JOIN students s ON s.student_id = a.student_id
             JOIN internship_opportunities o ON o.opportunity_id = a.opportunity_id
             JOIN employers e ON e.employer_id = o.employer_id
             WHERE a.application_id = ? AND e.employer_id = ?",
            [$applicationId, $employerId]
        );

        if (!$application) {
            throw new RuntimeException('The application is not available to this employer.');
        }
        if ($application['status'] !== 'approved') {
            throw new RuntimeException('Only approved applications can use acceptance-letter templates.');
        }

        $formatDate = static function ($value) {
            return $value ? date('d F Y', strtotime($value)) : 'To be confirmed';
        };
        $values = [
            'student_name' => (string)($application['student_name'] ?? ''),
            'current_date' => date('d F Y'),
            'company_name' => (string)($application['company_name'] ?? ''),
            'opportunity_title' => (string)($application['opportunity_title'] ?? ''),
            'student_number' => (string)($application['student_number'] ?? ''),
            'course' => (string)($application['course'] ?? ''),
            'company_address' => (string)($application['company_address'] ?? ''),
            'contact_name' => (string)($application['contact_name'] ?? ''),
            'contact_email' => (string)($application['contact_email'] ?? ''),
            'contact_phone' => (string)($application['contact_phone'] ?? ''),
            'work_location' => (string)($application['work_location'] ?? ''),
            'start_date' => $formatDate($application['start_date'] ?? null),
            'end_date' => $formatDate($application['end_date'] ?? null),
            'academic_year' => (string)($application['academic_year'] ?? ''),
            'supervisor_name' => (string)($application['supervisor_name'] ?? ''),
            'supervisor_email' => (string)($application['supervisor_email'] ?? ''),
        ];

        if ($template['extension'] === 'pdf') {
            $pdfTemplate = validateAcceptanceTemplatePdf($template['path']);
            if (!$pdfTemplate['fillable']) {
                $pdf = file_get_contents($template['path']);
                if ($pdf === false) {
                    throw new RuntimeException('The PDF template could not be read.');
                }

                return savePrivateAcceptanceTemplatePdf($applicationId, $pdf);
            }

            $temporaryDirectory = BASE_PATH . '/temp/acceptance-template-' . bin2hex(random_bytes(12));
            if (!mkdir($temporaryDirectory, 0700, true)) {
                throw new RuntimeException('A temporary conversion directory could not be created.');
            }

            $xfdfPath = $temporaryDirectory . '/fields.xfdf';
            $outputPath = $temporaryDirectory . '/filled-template.pdf';
            try {
                $xfdf = buildAcceptanceTemplateXfdf($pdfTemplate['fields'], $values);
                if (file_put_contents($xfdfPath, $xfdf, LOCK_EX) === false) {
                    throw new RuntimeException('The PDF form data could not be prepared.');
                }

                runAcceptanceTemplatePdfTk([
                    $template['path'],
                    'fill_form',
                    $xfdfPath,
                    'output',
                    $outputPath,
                    'flatten',
                ]);
                $pdf = file_get_contents($outputPath);
                if ($pdf === false) {
                    throw new RuntimeException('PDFtk did not create the filled PDF.');
                }

                return savePrivateAcceptanceTemplatePdf($applicationId, $pdf);
            } finally {
                foreach ([$xfdfPath, $outputPath] as $temporaryFile) {
                    if (is_file($temporaryFile)) {
                        unlink($temporaryFile);
                    }
                }
                if (is_dir($temporaryDirectory)) {
                    rmdir($temporaryDirectory);
                }
            }
        }

        if (!extension_loaded('gd')) {
            throw new RuntimeException('Enable the PHP GD extension to convert DOCX templates to PDF.');
        }

        $variables = validateAcceptanceTemplateDocx($template['path']);
        $temporaryDirectory = BASE_PATH . '/temp/acceptance-template-' . bin2hex(random_bytes(12));
        if (!mkdir($temporaryDirectory, 0700, true)) {
            throw new RuntimeException('A temporary conversion directory could not be created.');
        }

        $temporaryDocx = $temporaryDirectory . '/filled-template.docx';
        $temporaryHtml = $temporaryDirectory . '/filled-template.html';
        try {
            $processor = new \PhpOffice\PhpWord\TemplateProcessor($template['path']);
            $processor->setMacroChars('{{', '}}');
            foreach ($variables as $variable) {
                $processor->setValue(
                    $variable,
                    htmlspecialchars((string)$values[$variable], ENT_QUOTES | ENT_XML1 | ENT_SUBSTITUTE, 'UTF-8')
                );
            }
            $processor->saveAs($temporaryDocx);

            $document = \PhpOffice\PhpWord\IOFactory::load($temporaryDocx);
            $htmlWriter = \PhpOffice\PhpWord\IOFactory::createWriter($document, 'HTML');
            $htmlWriter->save($temporaryHtml);
            $html = file_get_contents($temporaryHtml);
            if ($html === false || $html === '') {
                throw new RuntimeException('The filled template could not be converted to HTML.');
            }

            $options = new \Dompdf\Options();
            $options->set('defaultFont', 'DejaVu Sans');
            $options->set('isRemoteEnabled', false);
            $options->set('isPhpEnabled', false);

            $dompdf = new \Dompdf\Dompdf($options);
            $dompdf->loadHtml($html, 'UTF-8');
            $dompdf->setPaper('A4', 'portrait');
            $dompdf->render();

            return savePrivateAcceptanceTemplatePdf($applicationId, $dompdf->output());
        } finally {
            foreach ([$temporaryDocx, $temporaryHtml] as $temporaryFile) {
                if (is_file($temporaryFile)) {
                    unlink($temporaryFile);
                }
            }
            if (is_dir($temporaryDirectory)) {
                rmdir($temporaryDirectory);
            }
        }
    }
}
