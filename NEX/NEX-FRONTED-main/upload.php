<?php
declare(strict_types=1);
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/layout.php';
$user = require_user();

$competitions = db()->query(
    'SELECT id, name, category FROM competitions WHERE status IN ("LIVE", "UPCOMING") ORDER BY id'
)->fetchAll();

nex_header('NEX - Create Entry', 'upload');
?>
<section class="page">
  <div class="page-heading">
    <div><div class="eyebrow">Create</div><h1>Submit entry</h1>
    <p>Add a finished video to the next open competition.</p></div>
    <a class="secondary-button" href="index.php">Cancel</a>
  </div>

  <form class="upload-grid" id="uploadForm" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <label class="dropzone" id="dropzone">
      <input type="file" accept="video/*" hidden id="videoFile" name="video">
      <div>
        <div class="dropzone-icon">↑</div>
        <h2 id="dropTitle">Choose a video</h2>
        <p id="dropText" style="color:var(--secondary)">MP4, MOV or WebM</p>
        <span class="secondary-button" style="margin-top:12px">Browse files</span>
      </div>
    </label>

    <aside class="card upload-panel">
      <div class="field">
        <label for="caption">Caption</label>
        <textarea id="caption" name="caption" maxlength="150" placeholder="Tell people what makes this entry yours"></textarea>
      </div>
      <div class="field">
        <label for="competition">Competition</label>
        <select id="competition" name="competition_id">
          <?php foreach ($competitions as $competition): ?>
          <option value="<?= (int) $competition['id'] ?>">
            <?= htmlspecialchars($competition['name']) ?> — <?= htmlspecialchars($competition['category']) ?>
          </option>
          <?php endforeach; ?>
        </select>
      </div>
      <p class="upload-summary">
        Entry fee: <strong>$1.00</strong><br>
        Prize pool: <strong>$2,500</strong>
      </p>
      <button class="primary-button" id="submitEntry" type="submit" style="width:100%">Submit entry · $1.00</button>
    </aside>
  </form>
</section>
<?php nex_footer(''); ?>
<script>
const uploadForm = document.getElementById("uploadForm");
const videoFile = document.getElementById("videoFile");
videoFile.addEventListener("change", () => {
  if (!videoFile.files.length) return;
  document.getElementById("dropTitle").textContent = videoFile.files[0].name;
  document.getElementById("dropText").textContent = "Video selected and ready to submit";
  showToast("Video selected");
});
uploadForm.addEventListener("submit", async (event) => {
  event.preventDefault();
  if (!videoFile.files.length) {
    showToast("Choose a video first");
    return;
  }
  const response = await fetch("api/upload.php", {
    method: "POST",
    body: new FormData(uploadForm),
  });
  const data = await response.json();
  showToast(data.message || data.error || "Upload complete");
});
</script>
