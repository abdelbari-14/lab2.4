<?php
session_start();

if (!isset($_SESSION['history'])) {
    $_SESSION['history'] = [];
}


if (
    isset($_SERVER['HTTP_X_REQUESTED_WITH']) &&
    strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest'
) {
    header('Content-Type: application/json');

    /* -- CSV export ----------------------------------------- */
    if (isset($_POST['action']) && $_POST['action'] === 'export_csv') {
        $index  = intval($_POST['index']);
        $record = $_SESSION['history'][$index] ?? null;
        if (!$record) {
            echo json_encode(['success' => false, 'message' => 'Record not found.']);
            exit;
        }
        $csv = "Course,Credits,Grade,Grade Points\n";
        foreach ($record['rows'] as $row) {
            $csv .= implode(',', array_map(fn($v) => '"' . addslashes($v) . '"', $row)) . "\n";
        }
        $csv .= "\nGPA," . number_format($record['gpa'], 2) . "\n";
        echo json_encode([
            'success'  => true,
            'csv'      => base64_encode($csv),
            'filename' => 'gpa_' . $record['student'] . '_' . $record['semester'] . '.csv',
        ]);
        exit;
    }

    /* -- GPA calculation ------------------------------------ */
    $studentName = htmlspecialchars(trim($_POST['student_name'] ?? ''));
    $semester    = htmlspecialchars(trim($_POST['semester']     ?? ''));

    if (isset($_POST['course'], $_POST['credits'], $_POST['grade'])) {
        $courses      = $_POST['course'];
        $credits      = $_POST['credits'];
        $grades       = $_POST['grade'];
        $totalPoints  = 0;
        $totalCredits = 0;
        $rows         = [];

        // Server-side extra validation
        $seenCourses = [];
        $errors      = [];
        for ($i = 0; $i < count($courses); $i++) {
            $name = trim($courses[$i]);
            $cr   = floatval($credits[$i]);
            if ($cr > 6) {
                $errors[] = "\"$name\" exceeds the 6-credit limit.";
            }
            if (in_array(strtolower($name), $seenCourses)) {
                $errors[] = "Duplicate course name: \"$name\".";
            }
            $seenCourses[] = strtolower($name);
        }
        if (!empty($errors)) {
            echo json_encode(['success' => false, 'message' => implode(' ', $errors)]);
            exit;
        }

        $tableHtml  = '<table class="table table-bordered mt-3">';
        $tableHtml .= '<thead class="thead-dark">
                         <tr>
                           <th>Course</th><th>Credits</th>
                           <th>Grade</th><th>Grade Points</th>
                         </tr>
                       </thead><tbody>';

        for ($i = 0; $i < count($courses); $i++) {
            $course        = htmlspecialchars($courses[$i]);
            $cr            = floatval($credits[$i]);
            $g             = floatval($grades[$i]);
            if ($cr <= 0) continue;
            $pts           = $cr * $g;
            $totalPoints  += $pts;
            $totalCredits += $cr;
            $rows[]        = [$course, $cr, $g, $pts];
            $tableHtml    .= "<tr>
                               <td>$course</td><td>$cr</td>
                               <td>$g</td><td>$pts</td>
                             </tr>";
        }
        $tableHtml .= '</tbody></table>';

        if ($totalCredits > 0) {
            $gpa = $totalPoints / $totalCredits;
            if      ($gpa >= 3.7) { $interpretation = "Distinction"; }
            elseif  ($gpa >= 3.0) { $interpretation = "Merit";       }
            elseif  ($gpa >= 2.0) { $interpretation = "Pass";        }
            else                  { $interpretation = "Fail";        }

            $entry = [
                'student'        => $studentName ?: 'Unknown',
                'semester'       => $semester    ?: 'N/A',
                'gpa'            => $gpa,
                'interpretation' => $interpretation,
                'rows'           => $rows,
                'timestamp'      => date('Y-m-d H:i'),
            ];
            $_SESSION['history'][] = $entry;
            $idx = count($_SESSION['history']) - 1;

            echo json_encode([
                'success'      => true,
                'gpa'          => $gpa,
                'message'      => "Your GPA is " . number_format($gpa, 2) . " ($interpretation).",
                'tableHtml'    => $tableHtml,
                'historyIndex' => $idx,
                'historyRow'   => [
                    'student'        => $entry['student'],
                    'semester'       => $entry['semester'],
                    'gpa'            => number_format($gpa, 2),
                    'interpretation' => $interpretation,
                    'timestamp'      => $entry['timestamp'],
                    'index'          => $idx,
                ],
            ]);
        } else {
            echo json_encode(['success' => false, 'message' => 'No valid courses entered.']);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Data not received.']);
    }
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>GPA Calculator — Step 4</title>
  <!-- Bootstrap 4 CSS -->
  <link rel="stylesheet"
        href="https://stackpath.bootstrapcdn.com/bootstrap/4.5.2/css/bootstrap.min.css">

  <style>
    body             { background-color: #e9ecef; }
    h1               { color: #007BFF; }
    .course-row      { margin-bottom: 8px; }
    #historyTable th { background-color: #007BFF; color: #fff; }
  </style>
</head>
<body>
<div class="container py-4">

  <h1>GPA Calculator</h1>

  <!-- ── Student info ─────────────────────────────────────── -->
  <div class="form-row mb-3">
    <div class="col">
      <input type="text" id="studentName" class="form-control"
             placeholder="Student name"
             data-toggle="tooltip" title="Enter your full name">
    </div>
    <div class="col">
      <input type="text" id="semester" class="form-control"
             placeholder="Semester (e.g. S1 2025)"
             data-toggle="tooltip" title="e.g. Semester 1 — 2025">
    </div>
  </div>

  <!-- ── Course form ──────────────────────────────────────── -->
  <form id="gpaForm">
    <div id="courses">
      <div class="course-row form-row mb-2">
        <div class="col">
          <input type="text" name="course[]" class="form-control"
                 placeholder="Course name" required>
        </div>
        <div class="col-2">
          <input type="number" name="credits[]" class="form-control"
                 placeholder="Credits" min="1" max="6" required
                 data-toggle="tooltip" title="Max 6 credits per course">
        </div>
        <div class="col-2">
          <select name="grade[]" class="form-control"
                  data-toggle="tooltip" title="A=4.0 · B=3.0 · C=2.0 · D=1.0 · F=0.0">
            <option value="4.0">A (4.0)</option>
            <option value="3.0">B (3.0)</option>
            <option value="2.0">C (2.0)</option>
            <option value="1.0">D (1.0)</option>
            <option value="0.0">F (0.0)</option>
          </select>
        </div>
      </div>
    </div>

    <button type="button" id="addCourse" class="btn btn-secondary mb-3">
      + Add Course
    </button><br>
    <button type="submit" class="btn btn-primary">Calculate GPA</button>
  </form>

  <!-- ── Previous history table ───────────────────────────── -->
  <?php if (!empty($_SESSION['history'])): ?>
  <div class="card mt-5">
    <div class="card-header"><strong>Previous GPA Calculations</strong></div>
    <div class="card-body p-0">
      <table class="table table-sm table-hover mb-0" id="historyTable">
        <thead class="thead-dark">
          <tr>
            <th>Student</th><th>Semester</th>
            <th>GPA</th><th>Result</th>
            <th>Date</th><th>Export</th>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($_SESSION['history'] as $idx => $rec): ?>
          <tr>
            <td><?= htmlspecialchars($rec['student'])       ?></td>
            <td><?= htmlspecialchars($rec['semester'])      ?></td>
            <td><?= number_format($rec['gpa'], 2)           ?></td>
            <td><?= htmlspecialchars($rec['interpretation']) ?></td>
            <td><?= htmlspecialchars($rec['timestamp'])      ?></td>
            <td>
              <button class="btn btn-sm btn-outline-secondary export-csv"
                      data-index="<?= $idx ?>">CSV</button>
            </td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
  <?php endif; ?>

</div><!-- /container -->

<!-- ── Result Modal ─────────────────────────────────────────── -->
<div class="modal fade" id="resultModal" tabindex="-1">
  <div class="modal-dialog modal-lg">
    <div class="modal-content">
      <div class="modal-header">
        <h5 class="modal-title">GPA Result</h5>
        <button type="button" class="close" data-dismiss="modal">&times;</button>
      </div>
      <div class="modal-body" id="modalBody"></div>
      <div class="modal-footer">
        <button type="button" id="modalExportCsv" class="btn btn-outline-secondary">
          Download CSV
        </button>
        <button type="button" class="btn btn-secondary" data-dismiss="modal">Close</button>
      </div>
    </div>
  </div>
</div>

</body>
</html>