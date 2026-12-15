<?php
header('Content-Type: application/json; charset=utf-8');
require_once 'db.php'; // Fichier dyal connexion PDO ($pdo)

$partie = $_GET['partie'] ?? 'all'; // 'all' (Examen Global), '1' (Partie 1), '2' (Partie 2)
$groupe = $_GET['groupe'] ?? 'all'; // 'all' wla smiyet l-groupe

try {
    // 1. Récupération de la liste des groupes distincts (des étudiants)
    $stmtGroupes = $pdo->query("SELECT DISTINCT groupe FROM users WHERE role = 'etudiant' AND groupe IS NOT NULL AND groupe != '' ORDER BY groupe ASC");
    $groupesList = $stmtGroupes->fetchAll(PDO::FETCH_COLUMN);

    // 2. Classement Top 10 Étudiants
    $params = [];
    $groupeCondition = "";
    if ($groupe !== 'all' && $groupe !== '') {
        $groupeCondition = " AND u.groupe = :groupe ";
        $params[':groupe'] = $groupe;
    }

    if ($partie === '1' || $partie === '2') {
        // Filtre par Partie spécifique (Partie 1 ou Partie 2) -> Score sur 20
        $params[':partie_id'] = (int)$partie;
        $sqlTop10 = "
            SELECT 
                u.id AS user_id,
                u.nom_complet,
                u.groupe,
                best.best_score AS score_obtenu,
                best.total_questions AS total_max,
                ROUND((best.best_score / best.total_questions) * 100) AS pourcentage,
                best.min_temps AS temps_secondes
            FROM users u
            INNER JOIN (
                SELECT 
                    t1.user_id,
                    t1.score AS best_score,
                    t1.total_questions,
                    MIN(t1.temps_secondes) AS min_temps
                FROM tentatives t1
                INNER JOIN (
                    SELECT user_id, MAX(score) AS max_s
                    FROM tentatives
                    WHERE partie_id = :partie_id
                    GROUP BY user_id
                ) t2 ON t1.user_id = t2.user_id AND t1.score = t2.max_s
                WHERE t1.partie_id = :partie_id
                GROUP BY t1.user_id, t1.score, t1.total_questions
            ) best ON u.id = best.user_id
            WHERE u.role = 'etudiant' $groupeCondition
            ORDER BY best.best_score DESC, best.min_temps ASC
            LIMIT 10
        ";
    } else {
        // Examen Global (Combiné : Meilleur score Partie 1 + Meilleur score Partie 2 -> Score sur 40)
        $sqlTop10 = "
            SELECT 
                u.id AS user_id,
                u.nom_complet,
                u.groupe,
                SUM(p_best.best_score) AS score_obtenu,
                SUM(p_best.total_questions) AS total_max,
                ROUND((SUM(p_best.best_score) / SUM(p_best.total_questions)) * 100) AS pourcentage,
                SUM(p_best.min_temps) AS temps_secondes
            FROM users u
            INNER JOIN (
                SELECT 
                    t1.user_id,
                    t1.partie_id,
                    t1.score AS best_score,
                    t1.total_questions,
                    MIN(t1.temps_secondes) AS min_temps
                FROM tentatives t1
                INNER JOIN (
                    SELECT user_id, partie_id, MAX(score) AS max_s
                    FROM tentatives
                    GROUP BY user_id, partie_id
                ) t2 ON t1.user_id = t2.user_id AND t1.partie_id = t2.partie_id AND t1.score = t2.max_s
                GROUP BY t1.user_id, t1.partie_id, t1.score, t1.total_questions
            ) p_best ON u.id = p_best.user_id
            WHERE u.role = 'etudiant' $groupeCondition
            GROUP BY u.id, u.nom_complet, u.groupe
            ORDER BY score_obtenu DESC, temps_secondes ASC
            LIMIT 10
        ";
    }

    $stmtTop = $pdo->prepare($sqlTop10);
    $stmtTop->execute($params);
    $top10 = $stmtTop->fetchAll(PDO::FETCH_ASSOC);

    // 3. Calcul automatique des moyennes de groupe (pour l'émulation collective)
    $partieCondGroupe = "";
    $paramsGrp = [];
    if ($partie === '1' || $partie === '2') {
        $partieCondGroupe = " WHERE partie_id = :partie_id ";
        $paramsGrp[':partie_id'] = (int)$partie;
    }

    $sqlGroupesStats = "
        SELECT 
            u.groupe,
            COUNT(DISTINCT user_scores.user_id) AS nb_etudiants,
            ROUND(AVG(user_scores.pct), 1) AS moyenne_pct,
            ROUND(AVG(user_scores.total_pts), 1) AS moyenne_score,
            MAX(user_scores.max_pts) AS bareme_max
        FROM users u
        INNER JOIN (
            SELECT 
                user_id,
                SUM(best_s) AS total_pts,
                SUM(tot_q) AS max_pts,
                (SUM(best_s) / SUM(tot_q)) * 100 AS pct
            FROM (
                SELECT user_id, partie_id, MAX(score) AS best_s, MAX(total_questions) AS tot_q
                FROM tentatives
                $partieCondGroupe
                GROUP BY user_id, partie_id
            ) sub
            GROUP BY user_id
        ) user_scores ON u.id = user_scores.user_id
        WHERE u.role = 'etudiant' AND u.groupe IS NOT NULL AND u.groupe != ''
        GROUP BY u.groupe
        ORDER BY moyenne_pct DESC, nb_etudiants DESC
    ";

    $stmtGrpStats = $pdo->prepare($sqlGroupesStats);
    $stmtGrpStats->execute($paramsGrp);
    $groupesStats = $stmtGrpStats->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'status' => 'success',
        'top10' => $top10,
        'groupes_stats' => $groupesStats,
        'groupes_list' => $groupesList
    ]);

} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['status' => 'error', 'message' => 'Erreur serveur : ' . $e->getMessage()]);
}