<?php
// includes/settings_helper.php - Site settings management functions

// Prevent direct access
if (!defined('BASE_PATH')) {
    require_once dirname(__DIR__) . '/config/config.php';
}

// ============================================
// GET SITE SETTINGS
// NOTE: functions.php already defines this with the same signature
// (including the $forceRefresh parameter). The function_exists guard
// here means whichever file loads first wins. config.php loads
// functions.php first, so the active version is functions.php's —
// but the signature here matches, so behavior is identical.
// ============================================
if (!function_exists('getSiteSettings')) {
    function getSiteSettings($forceRefresh = false) {
        static $settings = null;

        if ($forceRefresh === true) {
            $settings = null;
        }

        if ($settings === null) {
            $settings = dbFetchOne("SELECT * FROM site_settings WHERE setting_id = 1");

            if (!$settings) {
                $settings = createDefaultSiteSettings();
            }
        }

        return $settings;
    }
}

// ============================================
// GET DEFAULT SITE SETTINGS
// ============================================
if (!function_exists('getDefaultSiteSettings')) {
    function getDefaultSiteSettings() {
        return [
            'setting_id'     => 1,
            'site_name'      => DEFAULT_SITE_NAME,
            'site_logo_path' => DEFAULT_LOGO_PATH,
            'site_motto'     => DEFAULT_MOTTO,
            'updated_at'     => date('Y-m-d H:i:s'),
            'updated_by'     => null
        ];
    }
}

// ============================================
// CREATE DEFAULT SITE SETTINGS
// ============================================
if (!function_exists('createDefaultSiteSettings')) {
    function createDefaultSiteSettings() {
        try {
            $defaults = getDefaultSiteSettings();

            dbInsert('site_settings', [
                'setting_id'     => 1,
                'site_name'      => $defaults['site_name'],
                'site_logo_path' => $defaults['site_logo_path'],
                'site_motto'     => $defaults['site_motto']
            ]);

            error_log("Default site settings created");
            return $defaults;

        } catch (Exception $e) {
            error_log("Error creating default site settings: " . $e->getMessage());
            return getDefaultSiteSettings();
        }
    }
}

// ============================================
// UPDATE SITE SETTINGS
// ============================================
if (!function_exists('updateSiteSettings')) {
    function updateSiteSettings($data, $updatedBy = null) {
        try {
            $allowedFields = ['site_name', 'site_logo_path', 'site_motto'];
            $updateData = [];
            $changedFields = [];

            foreach ($allowedFields as $field) {
                if (isset($data[$field])) {
                    $updateData[$field] = trim($data[$field]);
                    $changedFields[] = $field;
                }
            }

            if (empty($updateData)) {
                error_log("No valid fields to update");
                return false;
            }

            $updateData['updated_at'] = date('Y-m-d H:i:s');
            if ($updatedBy !== null) {
                $updateData['updated_by'] = $updatedBy;
            }

            $result = dbUpdate('site_settings', $updateData, 'setting_id = 1', []);

            if ($result) {
                // Clear the static cache so the next getSiteSettings()
                // call re-reads from the DB within this same request.
                if (function_exists('getSiteSettings')) {
                    getSiteSettings(true);
                }

                if (function_exists('logAction') && $updatedBy !== null) {
                    logAction(
                        $updatedBy,
                        'changed_site_settings',
                        'site_settings',
                        1,
                        "Changed fields: " . implode(', ', $changedFields)
                    );
                }

                error_log("Site settings updated: " . implode(', ', $changedFields));
                return true;
            }

            return false;

        } catch (Exception $e) {
            error_log("Error updating site settings: " . $e->getMessage());
            return false;
        }
    }
}

// ============================================
// RESET SITE SETTINGS
// ============================================
if (!function_exists('resetSiteSettings')) {
    function resetSiteSettings($updatedBy = null) {
        try {
            $defaults = getDefaultSiteSettings();

            $updateData = [
                'site_name'      => $defaults['site_name'],
                'site_logo_path' => $defaults['site_logo_path'],
                'site_motto'     => $defaults['site_motto'],
                'updated_at'     => date('Y-m-d H:i:s')
            ];

            if ($updatedBy !== null) {
                $updateData['updated_by'] = $updatedBy;
            }

            $result = dbUpdate('site_settings', $updateData, 'setting_id = 1', []);

            if ($result) {
                if (function_exists('getSiteSettings')) {
                    getSiteSettings(true);
                }

                if (function_exists('logAction') && $updatedBy !== null) {
                    logAction(
                        $updatedBy,
                        'reset_site_settings',
                        'site_settings',
                        1,
                        'Reset site settings to defaults'
                    );
                }

                error_log("Site settings reset to defaults");
                return true;
            }

            return false;

        } catch (Exception $e) {
            error_log("Error resetting site settings: " . $e->getMessage());
            return false;
        }
    }
}

// ============================================
// GET SITE NAME
// ============================================
if (!function_exists('getSiteName')) {
    function getSiteName() {
        $settings = getSiteSettings();
        return $settings['site_name'] ?? DEFAULT_SITE_NAME;
    }
}

// ============================================
// GET SITE LOGO (raw filename/value from DB)
// ============================================
if (!function_exists('getSiteLogo')) {
    function getSiteLogo() {
        $settings = getSiteSettings();
        return $settings['site_logo_path'] ?? DEFAULT_LOGO_PATH;
    }
}

// ============================================
// GET SITE MOTTO
// ============================================
if (!function_exists('getSiteMotto')) {
    function getSiteMotto() {
        $settings = getSiteSettings();
        return $settings['site_motto'] ?? DEFAULT_MOTTO;
    }
}

// ============================================
// GET SITE LOGO URL
// Resolves the logo to a public URL, checking (in order):
//   1. Absolute URL (if DB value is already a full URL)
//   2. public/uploads/site/<filename>   (uploaded logos)
//   3. public/assets/images/<filename>  (bundled/default logos)
//   4. Fallback: default-logo.png in assets/images
// ============================================
if (!function_exists('getSiteLogoUrl')) {
    function getSiteLogoUrl() {
        $logo = getSiteLogo();

        if (empty($logo)) {
            return ASSETS_URL . '/images/default-logo.png';
        }

        // Absolute URL already
        if (filter_var($logo, FILTER_VALIDATE_URL)) {
            return $logo;
        }

        // Uploaded logo
        if (file_exists(SITE_UPLOAD_PATH . '/' . $logo)) {
            return PUBLIC_URL . '/uploads/site/' . $logo;
        }

        // Bundled asset
        if (file_exists(PUBLIC_PATH . '/assets/images/' . $logo)) {
            return ASSETS_URL . '/images/' . $logo;
        }

        // Default fallback
        return ASSETS_URL . '/images/default-logo.png';
    }
}

// ============================================
// UPLOAD SITE LOGO
// ============================================
if (!function_exists('uploadSiteLogo')) {
    function uploadSiteLogo($file, $userId = null) {
        $result = [
            'success' => false,
            'message' => '',
            'path'    => ''
        ];

        try {
            if (!isset($file) || $file['error'] === UPLOAD_ERR_NO_FILE) {
                $result['message'] = 'No file uploaded.';
                return $result;
            }

            if ($file['error'] !== UPLOAD_ERR_OK) {
                $result['message'] = 'Upload failed with error code: ' . $file['error'];
                return $result;
            }

            if ($file['size'] > MAX_FILE_SIZE) {
                $result['message'] = 'File size exceeds the maximum allowed size of ' . (MAX_FILE_SIZE / 1024 / 1024) . 'MB.';
                return $result;
            }

            $imageInfo = getimagesize($file['tmp_name']);
            if (!$imageInfo) {
                $result['message'] = 'Uploaded file is not a valid image.';
                return $result;
            }

            $minWidth  = 200;
            $minHeight = 200;
            if ($imageInfo[0] < $minWidth || $imageInfo[1] < $minHeight) {
                $result['message'] = "Logo must be at least {$minWidth}x{$minHeight} pixels.";
                return $result;
            }

            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            $allowedExtensions = ['jpg', 'jpeg', 'png', 'gif', 'svg', 'webp'];
            if (!in_array($ext, $allowedExtensions)) {
                $result['message'] = 'File type not allowed. Use: ' . implode(', ', $allowedExtensions);
                return $result;
            }

            $filename = 'logo_' . time() . '_' . bin2hex(random_bytes(8)) . '.' . $ext;
            $targetPath = SITE_UPLOAD_PATH . '/' . $filename;

            if (!file_exists(SITE_UPLOAD_PATH)) {
                mkdir(SITE_UPLOAD_PATH, 0755, true);
            }

            if (move_uploaded_file($file['tmp_name'], $targetPath)) {
                $oldLogo = getSiteLogo();

                if (updateSiteSettings(['site_logo_path' => $filename], $userId)) {
                    // Clean up the previous custom logo (if any)
                    if ($oldLogo && $oldLogo !== DEFAULT_LOGO_PATH && $oldLogo !== $filename) {
                        $oldPath = SITE_UPLOAD_PATH . '/' . $oldLogo;
                        if (file_exists($oldPath)) {
                            unlink($oldPath);
                        }
                    }

                    $result['success'] = true;
                    $result['message'] = 'Logo uploaded successfully!';
                    $result['path']    = $filename;
                } else {
                    // Roll back the file if the DB write failed
                    if (file_exists($targetPath)) {
                        unlink($targetPath);
                    }
                    $result['message'] = 'Failed to update site settings.';
                }
            } else {
                $result['message'] = 'Failed to move uploaded file.';
            }

        } catch (Exception $e) {
            error_log("Error uploading logo: " . $e->getMessage());
            $result['message'] = 'An error occurred while uploading the logo.';
        }

        return $result;
    }
}

// ============================================
// DELETE SITE LOGO
// ============================================
if (!function_exists('deleteSiteLogo')) {
    function deleteSiteLogo($userId = null) {
        try {
            $currentLogo = getSiteLogo();

            if ($currentLogo === DEFAULT_LOGO_PATH) {
                return false;
            }

            if (updateSiteSettings(['site_logo_path' => DEFAULT_LOGO_PATH], $userId)) {
                $path = SITE_UPLOAD_PATH . '/' . $currentLogo;
                if (file_exists($path)) {
                    unlink($path);
                }
                return true;
            }

            return false;

        } catch (Exception $e) {
            error_log("Error deleting logo: " . $e->getMessage());
            return false;
        }
    }
}

// ============================================
// THEME SETTINGS (Phase 2 stubs)
// ============================================
if (!function_exists('getThemeSettings')) {
    function getThemeSettings() {
        return [
            'dark_mode'    => false,
            'accent_color' => '#3E6291'
        ];
    }
}

if (!function_exists('updateThemeSettings')) {
    function updateThemeSettings($data, $userId = null) {
        if (function_exists('logAction') && $userId !== null) {
            logAction(
                $userId,
                'changed_theme_settings',
                'theme_settings',
                1,
                "Updated: " . json_encode($data)
            );
        }
        return true;
    }
}

// ============================================
// MAINTENANCE MODE
// ============================================
if (!function_exists('isMaintenanceMode')) {
    function isMaintenanceMode() {
        return file_exists(BASE_PATH . '/.maintenance');
    }
}

if (!function_exists('enableMaintenanceMode')) {
    function enableMaintenanceMode($message = 'Site is currently under maintenance. Please check back later.') {
        try {
            $content = '<?php' . "\n" . '// Maintenance Mode' . "\n" . '$message = ' . var_export($message, true) . ';' . "\n" . '?>';
            return file_put_contents(BASE_PATH . '/.maintenance', $content) !== false;
        } catch (Exception $e) {
            error_log("Error enabling maintenance mode: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('disableMaintenanceMode')) {
    function disableMaintenanceMode() {
        try {
            if (file_exists(BASE_PATH . '/.maintenance')) {
                return unlink(BASE_PATH . '/.maintenance');
            }
            return true;
        } catch (Exception $e) {
            error_log("Error disabling maintenance mode: " . $e->getMessage());
            return false;
        }
    }
}

if (!function_exists('getMaintenanceMessage')) {
    function getMaintenanceMessage() {
        if (!isMaintenanceMode()) {
            return null;
        }

        try {
            $content = file_get_contents(BASE_PATH . '/.maintenance');
            if (preg_match('/\$message = \'(.*?)\';/', $content, $matches)) {
                return $matches[1];
            }
            return 'Site is currently under maintenance. Please check back later.';
        } catch (Exception $e) {
            return 'Site is currently under maintenance. Please check back later.';
        }
    }
}

// ============================================
// END OF SETTINGS HELPER
// ============================================