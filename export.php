<?php
// admin/export.php - VERSION FINALE AVEC PDF + EXCEL
require_once '../config/connexion.php';
checkRole('admin');

$type = $_GET['type'] ?? 'transactions';
$format = $_GET['format'] ?? 'csv';

// Récupérer les données
switch ($type) {
    case 'transactions':
        $data = $pdo->query("
            SELECT t.*, cs.numero_compte as source, cd.numero_compte as dest
            FROM transactions t
            LEFT JOIN comptes cs ON t.compte_source_id = cs.compte_id
            LEFT JOIN comptes cd ON t.compte_dest_id = cd.compte_id
            ORDER BY t.date_transaction DESC
        ")->fetchAll();
        $headers = ['ID', 'Type', 'Montant', 'Source', 'Destination', 'Description', 'Date', 'Statut'];
        $title = 'Liste des Transactions';
        break;
        
    case 'clients':
        $data = $pdo->query("
            SELECT u.*, COUNT(c.compte_id) as nb_comptes
            FROM utilisateurs u
            LEFT JOIN comptes c ON u.utilisateur_id = c.utilisateur_id
            WHERE u.role = 'client'
            GROUP BY u.utilisateur_id
        ")->fetchAll();
        $headers = ['ID', 'Nom', 'Prénom', 'Email', 'Téléphone', 'Statut', 'Comptes', 'Créé le'];
        $title = 'Liste des Clients';
        break;
        
    case 'comptes':
        $data = $pdo->query("
            SELECT c.*, u.nom, u.prenom
            FROM comptes c
            JOIN utilisateurs u ON c.utilisateur_id = u.utilisateur_id
        ")->fetchAll();
        $headers = ['ID', 'Client', 'Numéro', 'Type', 'Solde', 'Statut', 'Ouverture'];
        $title = 'Liste des Comptes';
        break;
        
    default:
        die("Type invalide!");
}

// === EXPORT CSV (Excel) ===
if ($format === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $type . '_' . date('Y-m-d') . '.csv"');
    
    $output = fopen('php://output', 'w');
    fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF));
    
    fputcsv($output, [$title]);
    fputcsv($output, ['Exporté le: ' . date('d/m/Y H:i')]);
    fputcsv($output, []);
    fputcsv($output, $headers);
    
    foreach ($data as $row) {
        $line = [];
        switch ($type) {
            case 'transactions':
                $line = [
                    $row['id_transactions'],
                    $row['type'],
                    $row['montant'],
                    $row['source'] ?? '-',
                    $row['dest'] ?? '-',
                    $row['description'] ?? '-',
                    $row['date_transaction'],
                    $row['statut']
                ];
                break;
            case 'clients':
                $line = [
                    $row['utilisateur_id'],
                    $row['nom'],
                    $row['prenom'],
                    $row['email'],
                    $row['telephone'] ?? '-',
                    $row['statut'],
                    $row['nb_comptes'],
                    $row['created_at']
                ];
                break;
            case 'comptes':
                $line = [
                    $row['compte_id'],
                    ($row['prenom'] ?? '') . ' ' . ($row['nom'] ?? ''),
                    $row['numero_compte'],
                    $row['type_compte'],
                    $row['solde'],
                    $row['statut'],
                    $row['date_ouverture']
                ];
                break;
        }
        fputcsv($output, $line);
    }
    fclose($output);
    exit;
}

// === EXPORT PDF ===
if ($format === 'pdf') {
    // Simple HTML to PDF
    header('Content-Type: text/html; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $type . '_' . date('Y-m-d') . '.html"');
    // Note: Pour vrai PDF, il faut library comme TCPDF ou DomPDF
    
    echo '<!DOCTYPE html>
    <html>
    <head>
        <meta charset="UTF-8">
        <title>' . $title . '</title>
        <style>
            body { font-family: Arial, sans-serif; margin: 20px; }
            h1 { color: #667eea; text-align: center; }
            .info { text-align: center; color: #666; margin-bottom: 20px; }
            table { width: 100%; border-collapse: collapse; margin-top: 20px; }
            th { background: #667eea; color: white; padding: 12px; text-align: left; }
            td { padding: 10px; border-bottom: 1px solid #ddd; }
            tr:nth-child(even) { background: #f5f5f5; }
            .footer { text-align: center; margin-top: 30px; color: #999; font-size: 12px; }
        </style>
    </head>
    <body>
        <h1>🏦 Banque HBE</h1>
        <h2>' . $title . '</h2>
        <div class="info">Exporté le: ' . date('d/m/Y H:i') . '</div>
        
        <table>
            <thead>
                <tr>';
                foreach ($headers as $h) {
                    echo '<th>' . $h . '</th>';
                }
                echo '</tr>
            </thead>
            <tbody>';
            
            foreach ($data as $row) {
                echo '<tr>';
                switch ($type) {
                    case 'transactions':
                        echo '<td>' . ($row['id_transactions'] ?? '-') . '</td>';
                        echo '<td>' . ($row['type'] ?? '-') . '</td>';
                        echo '<td>' . ($row['montant'] ?? '0') . ' DH</td>';
                        echo '<td>' . ($row['source'] ?? '-') . '</td>';
                        echo '<td>' . ($row['dest'] ?? '-') . '</td>';
                        echo '<td>' . ($row['description'] ?? '-') . '</td>';
                        echo '<td>' . ($row['date_transaction'] ?? '-') . '</td>';
                        echo '<td>' . ($row['statut'] ?? '-') . '</td>';
                        break;
                    case 'clients':
                        echo '<td>' . ($row['utilisateur_id'] ?? '-') . '</td>';
                        echo '<td>' . ($row['nom'] ?? '-') . '</td>';
                        echo '<td>' . ($row['prenom'] ?? '-') . '</td>';
                        echo '<td>' . ($row['email'] ?? '-') . '</td>';
                        echo '<td>' . ($row['telephone'] ?? '-') . '</td>';
                        echo '<td>' . ($row['statut'] ?? '-') . '</td>';
                        echo '<td>' . ($row['nb_comptes'] ?? '0') . '</td>';
                        echo '<td>' . ($row['created_at'] ?? '-') . '</td>';
                        break;
                    case 'comptes':
                        echo '<td>' . ($row['compte_id'] ?? '-') . '</td>';
                        echo '<td>' . (($row['prenom'] ?? '') . ' ' . ($row['nom'] ?? '')) . '</td>';
                        echo '<td>' . ($row['numero_compte'] ?? '-') . '</td>';
                        echo '<td>' . ($row['type_compte'] ?? '-') . '</td>';
                        echo '<td>' . ($row['solde'] ?? '0') . ' DH</td>';
                        echo '<td>' . ($row['statut'] ?? '-') . '</td>';
                        echo '<td>' . ($row['date_ouverture'] ?? '-') . '</td>';
                        break;
                }
                echo '</tr>';
            }
            
            echo '</tbody>
        </table>
        
        <div class="footer">
            © ' . date('Y') . ' Banque HBE - Document confidentiel
        </div>
    </body>
    </html>';
    exit;
}

// Si format non reconnu
die("Format non supporté. Utilisez 'csv' ou 'pdf'");
?>