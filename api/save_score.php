<?php
require_once "db.php";

$data = json_decode(file_get_contents("php://input"), true);

if (empty($data['user_id']) || empty($data['partie_id']) || !isset($data['score']) || empty($data['total_questions'])) {
    http_response_code(400);
    echo json_encode(["success" => false, "message" => "Données incomplètes pour enregistrer le score."]);
    exit;
}

$userId = (int) $data['user_id'];
$partieId = (int) $data['partie_id'];
$score = (int) $data['score'];
$total = (int) $data['total_questions'];
$temps = isset($data['temps_secondes']) ? (int) $data['temps_secondes'] : 0;

try {
    $stmt = $pdo->prepare("INSERT INTO tentatives (user_id, partie_id, score, total_questions, temps_secondes) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$userId, $partieId, $score, $total, $temps]);

    echo json_encode([
        "success" => true,
        "message" => "Score enregistré dans la base de données !"
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(["success" => false, "message" => "Erreur SQL : " . $e->getMessage()]);
}
?>