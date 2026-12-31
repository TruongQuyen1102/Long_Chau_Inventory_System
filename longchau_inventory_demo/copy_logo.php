<?php
$src = "C:/Users/Admin1/.gemini/antigravity/brain/40fc590f-8c62-4701-b4a4-13239c3b70e4/media__1780425178419.png";
$dst_dir = "assets/images";

if (!is_dir($dst_dir)) {
    if (mkdir($dst_dir, 0777, true)) {
        echo "Created directory: " . $dst_dir . "\n";
    } else {
        echo "Failed to create directory: " . $dst_dir . "\n";
        exit;
    }
}

if (file_exists($src)) {
    if (copy($src, $dst_dir . "/logo.png")) {
        echo "Success: Logo copied successfully to " . $dst_dir . "/logo.png\n";
    } else {
        echo "Error: Failed to copy logo.\n";
    }
} else {
    echo "Error: Source logo file not found at: " . $src . "\n";
}
?>
