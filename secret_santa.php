<?php
// List of participants
$participants = [
    "User1",
    "User2",
    "User3",
    "User4",
    "User5",
    "User6"
];

// Define couples or groups that should not be paired together
// Each sub-array contains people who should NOT give gifts to each other
$exclusions = [
    ["User1", "User2"],  // User1 and User2 are a couple
    ["User3", "User4"],  // User3 and User4 are a couple
    // Add more exclusion groups as needed
];

// Check if the list of participants is empty
if (empty($participants)) {
    echo "Error: The list of participants is empty.";
    die;
}

// Function to check if an assignment is valid (respects exclusions)
function isValidAssignment($santa, $recipient, $exclusions) {
    foreach ($exclusions as $group) {
        if (in_array($santa, $group) && in_array($recipient, $group)) {
            return false;
        }
    }
    return true;
}

// Function to create a valid Secret Santa assignment
function createSecretSanta($participants, $exclusions, $maxAttempts = 1000) {
    $attempts = 0;
    
    while ($attempts < $maxAttempts) {
        $shuffled = $participants;
        shuffle($shuffled);
        
        $valid = true;
        // Check if this arrangement respects all exclusions
        for ($i = 0; $i < count($shuffled); $i++) {
            $santa = $shuffled[$i];
            $recipient = $shuffled[($i + 1) % count($shuffled)];
            
            if (!isValidAssignment($santa, $recipient, $exclusions)) {
                $valid = false;
                break;
            }
        }
        
        if ($valid) {
            return $shuffled;
        }
        
        $attempts++;
    }
    
    return null; // No valid arrangement found
}

// Create the Secret Santa assignment
$arrangement = createSecretSanta($participants, $exclusions);

if ($arrangement === null) {
    echo "Error: Unable to create a valid Secret Santa arrangement with the given exclusions.\n";
    echo "Try reducing the number of exclusions or increasing the number of participants.";
    die;
}

// Create a file for each participant
foreach ($arrangement as $index => $name_of_santa) {
    // Assign the next participant as the secret Santa
    $recipient_index = ($index + 1) % count($arrangement);
    $recipient = $arrangement[$recipient_index];
    
    // Create a file "[name]-secret-santa.txt", this file will be the storage of secret Santa information
    $new_file = fopen($name_of_santa . "-secret-santa.txt", "w") or die("Error: Unable to open file");
    
    // Create the message
    $santa_msg = "Hey $name_of_santa, you are the secret Santa of $recipient\n";
    
    // DEBUG : Remove commentary to display the result
    //print($santa_msg);
    
    // Write the message in the file
    fwrite($new_file, $santa_msg) or die("Error: Unable to write to the file: $new_file\n");
    
    // Close the file
    fclose($new_file) or die("Error: Unable to close the file: $new_file\n");
}

echo "Secret Santa assignments created successfully!\n";
?>
