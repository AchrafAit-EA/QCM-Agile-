<?php
require_once "db.php";

// N-qraw les données li jayin mn Front-End (JSON)
$data = json_decode(file_get_contents("php://input"), true);

if (empty($data['nom_complet']) || empty($data['email']) || empty($data['password'])) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Tous les champs sont obligatoires."]);
    exit;
}

$nom = trim($data['nom_complet']);
$email = trim($data['email']);
$groupe = !empty($data['groupe']) ? trim($data['groupe']) : 'DEVOWFS';
$passwordHash = password_hash($data['password'], PASSWORD_DEFAULT);

try {
    // N-choufo wach l-email déjà m-sejjel
    $check = $pdo->prepare("SELECT id FROM users WHERE email = ?");
    $check->execute([$email]);
    if ($check->fetch()) {
        http_response_code(409);
        echo json_encode(["success" => false, "message" => "Cet email est déjà utilisé."]);
        exit;
    }

    // N-zido l-utilisateur f table users
    $stmt = $pdo->prepare("INSERT INTO users (nom_complet, email, password_hash, groupe) VALUES (?, ?, ?, ?)");
    $stmt->execute([$nom, $email, $passwordHash, $groupe]);

    echo json_encode([
        "success" => true,
        "message" => "Compte créé avec succès !",
        "user_id" => $pdo->lastInsertId()
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Erreur serveur : " . $e->getMessage()]);
}
?>