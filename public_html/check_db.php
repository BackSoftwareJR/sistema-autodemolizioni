<?php
// Script to check database structure
require_once 'includes/config.php';
require_once 'includes/db.php';

// Check bonifiche table structure
echo "BONIFICHE TABLE STRUCTURE:\n";
$result = mysqli_query($GLOBALS['db_connection'], "DESCRIBE bonifiche");
if (!$result) {
    echo "Error: " . mysqli_error($GLOBALS['db_connection']) . "\n";
} else {
    while ($row = mysqli_fetch_assoc($result)) {
        echo $row['Field'] . " - " . $row['Type'] . " - " . $row['Null'] . " - " . $row['Default'] . "\n";
    }
}

// Check if the table exists but with different column names
echo "\nCHECKING ACTUAL COLUMNS IN BONIFICHE TABLE:\n";
$result = mysqli_query($GLOBALS['db_connection'], "SELECT * FROM bonifiche LIMIT 1");
if (!$result) {
    echo "Error: " . mysqli_error($GLOBALS['db_connection']) . "\n";
} else {
    $fields = mysqli_fetch_fields($result);
    foreach ($fields as $field) {
        echo $field->name . "\n";
    }
}

// Check if the table exists
echo "\nCHECKING ALL TABLES:\n";
$result = mysqli_query($GLOBALS['db_connection'], "SHOW TABLES");
if (!$result) {
    echo "Error: " . mysqli_error($GLOBALS['db_connection']) . "\n";
} else {
    while ($row = mysqli_fetch_row($result)) {
        echo $row[0] . "\n";
    }
}
