<?php
/**
 * HouseRent - Crowdsourced To-Let Signboard Upload & OCR Auto-Fill
 *
 * Allows signed-in hunters and contributors to upload a street To-Let signboard photo,
 * scan phone & rent clues via core/ajax.php?action=ocr_scan, attach optional
 * building/room photos, and auto-merge/auto-restore duplicates by phone + area.
 */

require_once __DIR__ . '/core/db.php';
require_once __DIR__ . '/core/functions.php';

require_login();

$pdo         = get_db();
$user        = current_user();
$allowedCats = ['flat', 'bachelor', 'office', 'room_sublet', 'godown_sublet'];
$errors      = [];

$form = [
    'country_id'      => 0,
    'division_id'     => 0,
    'city_id'         => 0,
    'area_id'         => 0,
    'address_line'    => '',
    'title'           => '',
    'category'        => 'flat',
    'landlord_phone'  => '',
    'monthly_rent'    => '',
    'advance_deposit' => '',
    'bedrooms'        => '2',
    'bathrooms'       => '1',
    'floor_info'      => '',
    'description'     => '',
];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $form['country_id']      = max(0, (int) ($_POST['country_id'] ?? 0));
    $form['division_id']     = max(0, (int) ($_POST['division_id'] ?? 0));
    $form['city_id']         = max(0, (int) ($_POST['city_id'] ?? 0));
    $form['area_id']         = max(0, (int) ($_POST['area_id'] ?? 0));
    $form['address_line']    = trim((string) ($_POST['address_line'] ?? ''));
    $form['title']           = trim((string) ($_POST['title'] ?? ''));
    $rawCat                  = (string) ($_POST['category'] ?? 'flat');
    $form['category']        = in_array($rawCat, $allowedCats, true) ? $rawCat : 'flat';
    $form['landlord_phone']  = trim((string) ($_POST['landlord_phone'] ?? ''));
    $form['monthly_rent']    = trim((string) ($_POST['monthly_rent'] ?? ''));
    $form['advance_deposit'] = trim((string) ($_POST['advance_deposit'] ?? ''));
    $form['bedrooms']        = trim((string) ($_POST['bedrooms'] ?? '1'));
    $form['bathrooms']       = trim((string) ($_POST['bathrooms'] ?? '1'));
    $form['floor_info']      = trim((string) ($_POST['floor_info'] ?? ''));
    $form['description']     = trim((string) ($_POST['description'] ?? ''));

    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Security token expired. Please reload the page and try again.';
    }

    // Validate cascading location hierarchy integrity
    if ($form['country_id'] <= 0 || $form['division_id'] <= 0 || $form['city_id'] <= 0 || $form['area_id'] <= 0) {
        $errors[] = 'Please select Country, Division, City, and Area.';
    } else {
        $locStmt = $pdo->prepare('SELECT id, parent_id, level FROM locations WHERE id IN (?, ?, ?, ?)');
        $locStmt->execute([$form['country_id'], $form['division_id'], $form['city_id'], $form['area_id']]);
        $locRows = [];
        foreach ($locStmt->fetchAll() as $row) {
            $locRows[(int) $row['id']] = $row;
        }

        $validHierarchy = isset(
            $locRows[$form['country_id']],
            $locRows[$form['division_id']],
            $locRows[$form['city_id']],
            $locRows[$form['area_id']]
        )
            && $locRows[$form['country_id']]['level'] === 'country'
            && $locRows[$form['division_id']]['level'] === 'division'
            && (int) $locRows[$form['division_id']]['parent_id'] === $form['country_id']
            && $locRows[$form['city_id']]['level'] === 'city'
            && (int) $locRows[$form['city_id']]['parent_id'] === $form['division_id']
            && $locRows[$form['area_id']]['level'] === 'area'
            && (int) $locRows[$form['area_id']]['parent_id'] === $form['city_id'];

        if (!$validHierarchy) {
            $errors[] = 'Selected location hierarchy is invalid. Please re-select the dropdowns.';
        }
    }

    if (mb_strlen($form['address_line']) < 4) {
        $errors[] = 'Please enter a short street/house address (at least 4 characters).';
    }
    if (mb_strlen($form['title']) < 5) {
        $errors[] = 'Please enter a descriptive listing title (at least 5 characters).';
    }

    $normalizedPhone = normalize_phone($form['landlord_phone']);
    if (strlen($normalizedPhone) < 8) {
        $errors[] = 'Please enter a valid signboard phone number (at least 8 digits).';
    }

    $monthlyRent = (int) $form['monthly_rent'];
    if ($monthlyRent <= 0) {
        $errors[] = 'Please enter a valid monthly rent amount.';
    }

    // Validate mandatory signboard photo before saving anything to disk
    if (empty($_FILES['signboard_photo']) || (int) ($_FILES['signboard_photo']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        $errors[] = 'A To-Let signboard photo is required.';
    } else {
        $signCheck = validate_uploaded_image($_FILES['signboard_photo']);
        if (!$signCheck['ok']) {
            $errors[] = 'Signboard photo: ' . ($signCheck['error'] ?? 'Invalid file.');
        }
    }

    // Validate optional exterior photo
    $hasExterior = !empty($_FILES['exterior_photo'])
        && (int) ($_FILES['exterior_photo']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE;
    if ($hasExterior) {
        $extCheck = validate_uploaded_image($_FILES['exterior_photo']);
        if (!$extCheck['ok']) {
            $errors[] = 'Exterior photo: ' . ($extCheck['error'] ?? 'Invalid file.');
        }
    }

    // Validate optional interior photos (up to 4)
    $interiorFiles = [];
    if (!empty($_FILES['interior_photos']) && is_array($_FILES['interior_photos']['name'])) {
        $count = count($_FILES['interior_photos']['name']);
        for ($i = 0; $i < $count; $i++) {
            $errCode = (int) ($_FILES['interior_photos']['error'][$i] ?? UPLOAD_ERR_NO_FILE);
            if ($errCode === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $singleFile = [
                'name'     => $_FILES['interior_photos']['name'][$i] ?? '',
                'type'     => $_FILES['interior_photos']['type'][$i] ?? '',
                'tmp_name' => $_FILES['interior_photos']['tmp_name'][$i] ?? '',
                'error'    => $errCode,
                'size'     => $_FILES['interior_photos']['size'][$i] ?? 0,
            ];
            $intCheck = validate_uploaded_image($singleFile);
            if (!$intCheck['ok']) {
                $errors[] = 'Interior photo #' . ($i + 1) . ': ' . ($intCheck['error'] ?? 'Invalid file.');
            } else {
                $interiorFiles[] = $singleFile;
            }
        }

        if (count($interiorFiles) > 4) {
            $errors[] = 'You can upload up to 4 optional interior/room photos.';
        }
    }

    if (empty($errors)) {
        $savedPaths = [];

        $signSave = save_uploaded_image($_FILES['signboard_photo'], 'signboard');
        if (!$signSave['ok']) {
            $errors[] = $signSave['error'] ?? 'Could not save signboard photo.';
        } else {
            $signboardPath = (string) $signSave['path'];
            $savedPaths[]  = __DIR__ . '/' . $signboardPath;
            $extraImages   = [];

            if ($hasExterior) {
                $extSave = save_uploaded_image($_FILES['exterior_photo'], 'exterior');
                if ($extSave['ok']) {
                    $savedPaths[]  = __DIR__ . '/' . $extSave['path'];
                    $extraImages[] = ['path' => (string) $extSave['path'], 'type' => 'exterior'];
                } else {
                    $errors[] = $extSave['error'] ?? 'Could not save exterior photo.';
                }
            }

            if (empty($errors)) {
                foreach ($interiorFiles as $file) {
                    $intSave = save_uploaded_image($file, 'interior');
                    if ($intSave['ok']) {
                        $savedPaths[]  = __DIR__ . '/' . $intSave['path'];
                        $extraImages[] = ['path' => (string) $intSave['path'], 'type' => 'interior'];
                    } else {
                        $errors[] = $intSave['error'] ?? 'Could not save interior photo.';
                        break;
                    }
                }
            }

            if (empty($errors)) {
                $listingData = [
                    'country_id'      => $form['country_id'],
                    'division_id'     => $form['division_id'],
                    'city_id'         => $form['city_id'],
                    'area_id'         => $form['area_id'],
                    'title'           => $form['title'],
                    'category'        => $form['category'],
                    'monthly_rent'    => $monthlyRent,
                    'advance_deposit' => max(0, (int) $form['advance_deposit']),
                    'bedrooms'        => max(0, min(20, (int) $form['bedrooms'])),
                    'bathrooms'       => max(1, min(20, (int) $form['bathrooms'])),
                    'floor_info'      => $form['floor_info'],
                    'address_line'    => $form['address_line'],
                    'landlord_phone'  => $form['landlord_phone'],
                    'description'     => $form['description'],
                ];

                try {
                    $result = save_listing_or_auto_merge(
                        $pdo,
                        (int) $user['id'],
                        $listingData,
                        $signboardPath,
                        $extraImages
                    );

                    if ($result['mode'] === 'restored') {
                        flash_set('success', 'Matched an archived To-Let by phone & area! Merged your photos and auto-restored this listing to Active.');
                    } elseif ($result['mode'] === 'merged') {
                        flash_set('success', 'Matched an existing To-Let by phone & area! Merged your new signboard photo and updated last-seen time.');
                    } else {
                        flash_set('success', 'To-Let signboard published successfully!');
                    }

                    header('Location: details.php?id=' . (int) $result['listing_id']);
                    exit;
                } catch (Throwable $ex) {
                    foreach ($savedPaths as $diskFile) {
                        if (is_file($diskFile)) {
                            @unlink($diskFile);
                        }
                    }
                    $errors[] = 'Could not save the listing right now. Please try again.';
                }
            } else {
                foreach ($savedPaths as $diskFile) {
                    if (is_file($diskFile)) {
                        @unlink($diskFile);
                    }
                }
            }
        }
    }
}

// Pre-load cascading dropdown choices so POST validation errors preserve selections
$countries = $pdo->query("SELECT id, name FROM locations WHERE parent_id IS NULL AND level = 'country' ORDER BY name ASC")->fetchAll();
if ($form['country_id'] === 0 && count($countries) === 1) {
    $form['country_id'] = (int) $countries[0]['id'];
}

$divisions = [];
if ($form['country_id'] > 0) {
    $stmt = $pdo->prepare("SELECT id, name FROM locations WHERE parent_id = ? AND level = 'division' ORDER BY name ASC");
    $stmt->execute([$form['country_id']]);
    $divisions = $stmt->fetchAll();
}

$cities = [];
if ($form['division_id'] > 0) {
    $stmt = $pdo->prepare("SELECT id, name FROM locations WHERE parent_id = ? AND level = 'city' ORDER BY name ASC");
    $stmt->execute([$form['division_id']]);
    $cities = $stmt->fetchAll();
}

$areas = [];
if ($form['city_id'] > 0) {
    $stmt = $pdo->prepare("SELECT id, name FROM locations WHERE parent_id = ? AND level = 'area' ORDER BY name ASC");
    $stmt->execute([$form['city_id']]);
    $areas = $stmt->fetchAll();
}

render_header('Post To-Let Signboard');
?>

<div style="margin-bottom:18px;">
    <h1 style="font-size:24px; margin-bottom:4px;">Post a Street To-Let Signboard</h1>
    <p style="font-size:14px; color:var(--text-muted);">
        Snap a photo of any gate or wall To-Let notice, scan the landlord's phone with OCR, and publish to the community feed.
    </p>
</div>

<div class="post-layout">
    <div class="card">
        <?php if (!empty($errors)): ?>
            <div class="alert alert-error" role="alert">
                <?php foreach ($errors as $error): ?>
                    <div><?= e($error) ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form method="post" action="post_tolet.php" enctype="multipart/form-data">
            <input type="hidden" name="csrf_token" value="<?= e(csrf_token()) ?>">

            <h2 class="section-heading">1. Signboard Photo &amp; OCR Auto-Fill</h2>

            <div class="form-group">
                <label class="label" for="signboard_photo">To-Let Signboard Photo (Required)</label>
                <input
                    class="input"
                    type="file"
                    id="signboard_photo"
                    name="signboard_photo"
                    accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"
                    data-signboard-input
                    required
                >
                <p class="form-hint">Allowed formats: JPG, PNG, WebP (max 5 MB).</p>
            </div>

            <div class="ocr-preview-box" data-signboard-preview hidden>
                <img src="" alt="Selected To-Let signboard preview" data-signboard-preview-img>
            </div>

            <div class="ocr-actions-row">
                <button
                    type="button"
                    class="btn btn-secondary"
                    data-ocr-scan-btn
                    data-ajax-url="core/ajax.php"
                    data-csrf="<?= e(csrf_token()) ?>"
                    disabled
                >
                    Scan Phone from Signboard
                </button>
                <span class="form-hint" style="margin:0;">Optional: auto-fills phone, rent &amp; category if readable.</span>
            </div>

            <div class="alert alert-info" data-ocr-status hidden role="status"></div>

            <div class="form-row">
                <div class="form-group">
                    <label class="label" for="exterior_photo">Building Exterior Photo (Optional)</label>
                    <input class="input" type="file" id="exterior_photo" name="exterior_photo" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
                </div>

                <div class="form-group">
                    <label class="label" for="interior_photos">Room / Interior Photos (Optional, up to 4)</label>
                    <input class="input" type="file" id="interior_photos" name="interior_photos[]" multiple accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp">
                </div>
            </div>

            <h2 class="section-heading">2. Cascading Location</h2>

            <div class="form-row" data-location-chain data-ajax-url="core/ajax.php">
                <div class="form-group">
                    <label class="label" for="post_country_id">Country</label>
                    <select class="select" id="post_country_id" name="country_id" data-location-level="country" data-placeholder="Select Country" required>
                        <option value="">Select Country</option>
                        <?php foreach ($countries as $item): ?>
                            <option value="<?= (int) $item['id'] ?>"<?= $form['country_id'] === (int) $item['id'] ? ' selected' : '' ?>>
                                <?= e($item['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="label" for="post_division_id">Division</label>
                    <select class="select" id="post_division_id" name="division_id" data-location-level="division" data-placeholder="Select Division"<?= $form['country_id'] === 0 ? ' disabled' : '' ?> required>
                        <option value="">Select Division</option>
                        <?php foreach ($divisions as $item): ?>
                            <option value="<?= (int) $item['id'] ?>"<?= $form['division_id'] === (int) $item['id'] ? ' selected' : '' ?>>
                                <?= e($item['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="label" for="post_city_id">District / City</label>
                    <select class="select" id="post_city_id" name="city_id" data-location-level="city" data-placeholder="Select District / City"<?= $form['division_id'] === 0 ? ' disabled' : '' ?> required>
                        <option value="">Select District / City</option>
                        <?php foreach ($cities as $item): ?>
                            <option value="<?= (int) $item['id'] ?>"<?= $form['city_id'] === (int) $item['id'] ? ' selected' : '' ?>>
                                <?= e($item['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="label" for="post_area_id">Area / Upazila / Thana</label>
                    <select class="select" id="post_area_id" name="area_id" data-location-level="area" data-placeholder="Select Area / Upazila"<?= $form['city_id'] === 0 ? ' disabled' : '' ?> required>
                        <option value="">Select Area / Upazila</option>
                        <?php foreach ($areas as $item): ?>
                            <option value="<?= (int) $item['id'] ?>"<?= $form['area_id'] === (int) $item['id'] ? ' selected' : '' ?>>
                                <?= e($item['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label class="label" for="address_line">Road / House / Landmark</label>
                <input class="input" type="text" id="address_line" name="address_line" value="<?= e($form['address_line']) ?>" required placeholder="e.g. House 14, Road 6, Block B">
            </div>

            <h2 class="section-heading">3. Property &amp; Landlord Contact</h2>

            <div class="form-group">
                <label class="label" for="title">Listing Title</label>
                <input class="input" type="text" id="title" name="title" value="<?= e($form['title']) ?>" required placeholder="e.g. 2-Bed Family Flat near Mirpur 10 Metro">
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="label" for="category">Category</label>
                    <select class="select" id="category" name="category" data-ocr-category required>
                        <?php foreach ($allowedCats as $catCode): ?>
                            <option value="<?= e($catCode) ?>"<?= $form['category'] === $catCode ? ' selected' : '' ?>>
                                <?= e(category_label($catCode)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label class="label" for="landlord_phone">Landlord / Gate Phone</label>
                    <input class="input" type="text" id="landlord_phone" name="landlord_phone" value="<?= e($form['landlord_phone']) ?>" data-ocr-phone required placeholder="e.g. 01712-345678">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="label" for="monthly_rent">Monthly Rent</label>
                    <input class="input" type="number" min="1" id="monthly_rent" name="monthly_rent" value="<?= e($form['monthly_rent']) ?>" data-ocr-rent required placeholder="e.g. 18000">
                </div>

                <div class="form-group">
                    <label class="label" for="advance_deposit">Advance Deposit (Optional)</label>
                    <input class="input" type="number" min="0" id="advance_deposit" name="advance_deposit" value="<?= e($form['advance_deposit']) ?>" placeholder="e.g. 36000">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="label" for="bedrooms">Bedrooms</label>
                    <input class="input" type="number" min="0" max="20" id="bedrooms" name="bedrooms" value="<?= e($form['bedrooms']) ?>">
                </div>

                <div class="form-group">
                    <label class="label" for="bathrooms">Bathrooms</label>
                    <input class="input" type="number" min="1" max="20" id="bathrooms" name="bathrooms" value="<?= e($form['bathrooms']) ?>">
                </div>
            </div>

            <div class="form-group">
                <label class="label" for="floor_info">Floor / Level (Optional)</label>
                <input class="input" type="text" id="floor_info" name="floor_info" value="<?= e($form['floor_info']) ?>" placeholder="e.g. 3rd Floor or Ground Floor">
            </div>

            <div class="form-group">
                <label class="label" for="description">Signboard Notes &amp; Details</label>
                <textarea class="textarea" id="description" name="description" rows="4" placeholder="Write any extra notes from the board (e.g. gas line, lift, bachelor allowed, godown shutter size)..."><?= e($form['description']) ?></textarea>
            </div>

            <button type="submit" class="btn btn-primary btn-block">Publish To-Let Signboard</button>
        </form>
    </div>

    <aside class="card">
        <h2 class="section-heading">How Smart Auto-Merge Works</h2>
        <ul class="tips-list">
            <li><strong>OCR Auto-Fill:</strong> Upload a clear shot of the phone number and click <em>Scan Phone from Signboard</em>. If offline or handwritten, simply type the number manually.</li>
            <li><strong>Duplicate Protection:</strong> If the same phone number already exists in the same Area, HouseRent merges your new photos cleanly instead of creating duplicates.</li>
            <li><strong>Auto-Restore Archive:</strong> If an older grayed-out listing has that same phone &amp; Area, your upload automatically restores it back to <strong>Active</strong>!</li>
            <li><strong>Sublets &amp; Godowns:</strong> Choose <em>Room / Seat Sublet</em> or <em>Godown (Gudam) Sublet</em> when posting shared or storage boards.</li>
        </ul>
    </aside>
</div>

<?php render_footer(); ?>
