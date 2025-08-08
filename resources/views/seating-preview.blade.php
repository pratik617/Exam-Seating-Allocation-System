<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <title>Seating Preview</title>
  <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
  <style>
    .seat { width: 60px; height: 40px; text-align:center; vertical-align:middle; }
    .empty-seat { background:#f8f9fa; }
    .occupied-seat { background:#e9f7ef; }
    .special-seat { background:#fff3cd; font-weight:700; }
  </style>
</head>
<body class="p-4">
<div class="container">
  <h2>Seating Preview</h2>

  <div class="mb-3">
    <div class="form-check form-check-inline">
      <input class="form-check-input" type="checkbox" id="dept_sep" checked>
      <label class="form-check-label" for="dept_sep">Dept separation</label>
    </div>
    <div class="form-check form-check-inline">
      <input class="form-check-input" type="checkbox" id="subject_mix" checked>
      <label class="form-check-label" for="subject_mix">Subject mix</label>
    </div>
    <div class="form-check form-check-inline">
      <input class="form-check-input" type="checkbox" id="gender_balance" checked>
      <label class="form-check-label" for="gender_balance">Gender balance</label>
    </div>
    <button id="loadPreview" class="btn btn-primary btn-sm ms-3">Load Preview</button>
  </div>

  <div id="seatingOutput"></div>
</div>

<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>
<script>
$('#loadPreview').click(function(){
    const params = {
        dept_sep: $('#dept_sep').is(':checked') ? 1 : 0,
        subject_mix: $('#subject_mix').is(':checked') ? 1 : 0,
        gender_balance: $('#gender_balance').is(':checked') ? 1 : 0
    };
    $.get('/api/seating-preview', params, function(data){
        $('#seatingOutput').empty();
        $.each(data, function(roomName, info){
            if (roomName === '_warnings') return;
            const card = $('<div class="card mb-3"></div>');
            const cardBody = $('<div class="card-body"></div>');
            cardBody.append(`<h5 class="card-title">${roomName}</h5>`);
            cardBody.append(`<p><strong>Gender:</strong> ${info.gender_ratio} &nbsp; <strong>Subjects:</strong> ${info.subject_mix.join(', ')}</p>`);

            // layout table
            const tbl = $('<table class="table table-sm table-bordered"></table>');
            info.layout.forEach(function(row){
                const tr = $('<tr></tr>');
                row.forEach(function(cell){
                    const td = $('<td class="seat"></td>');
                    if (!cell) {
                        td.addClass('empty-seat').text('');
                    } else {
                        // show roll number; could fetch more via API if needed
                        td.addClass('occupied-seat').text(cell);
                    }
                    tr.append(td);
                });
                tbl.append(tr);
            });
            cardBody.append(tbl);

            if (info.warnings && info.warnings.length) {
                const wdiv = $('<div class="alert alert-warning"></div>');
                info.warnings.forEach(function(w){ wdiv.append(`<div>${w}</div>`); });
                cardBody.append(wdiv);
            }

            // CSV export link
            cardBody.append(`<a class="btn btn-outline-secondary btn-sm" href="/api/seating-export/${encodeURIComponent(roomName)}">Export CSV</a>`);

            card.append(cardBody);
            $('#seatingOutput').append(card);
        });

        // top-level warnings
        if (data._warnings) {
            const topWarn = $('<div class="alert alert-danger"></div>');
            topWarn.append('<h6>Global warnings</h6>');
            topWarn.append($('<pre>').text(JSON.stringify(data._warnings, null, 2)));
            $('#seatingOutput').prepend(topWarn);
        }
    });
});
</script>
</body>
</html>