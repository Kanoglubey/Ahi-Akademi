-- 003: Teslim için verilen XP saklanır; yeniden notlandırmada yalnızca fark uygulanır.

ALTER TABLE assignment_submissions ADD COLUMN xp_awarded INT NOT NULL DEFAULT 0 AFTER grade;

-- Daha önce notlanmış teslimler: o zamanki kurala göre verilmiş XP
UPDATE assignment_submissions s
JOIN assignments a ON a.id = s.assignment_id
SET s.xp_awarded = FLOOR(a.xp_reward * s.grade / 100)
WHERE s.status = 'graded' AND s.grade IS NOT NULL;
