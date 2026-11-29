-- Nizam -- grading scale bands (PostgreSQL parity backfill).
--
-- The MySQL migration 019 seeds the six standard percentage bands (A+ through
-- F) immediately after creating the default grading scale. The original
-- PostgreSQL twin (023) created the same table and the scale but never
-- inserted the bands, so a fresh online install had a default scale with zero
-- bands: report cards, exam sheets and academic standing all showed a
-- percentage with no letter grade, GPA point or pass/fail decision.
--
-- Additive and idempotent. It inserts only bands that are still missing, so an
-- existing PostgreSQL deployment that already configured its own bands is
-- left untouched.

INSERT INTO grading_scale_bands
  (grading_scale_id, band_label, min_score, max_score, gpa_point, is_passing, description_en, description_ar)
SELECT
  s.id,
  v.band_label,
  v.min_score,
  v.max_score,
  v.gpa_point,
  v.is_passing,
  v.description_en,
  v.description_ar
FROM grading_scales s
CROSS JOIN (VALUES
  ('A+', 95.00, 100.00, 4.00, TRUE,  'Excellent with Honors', 'ممتاز مع مرتبة الشرف'),
  ('A',  85.00,  94.99, 3.75, TRUE,  'Excellent',             'ممتاز'),
  ('B',  75.00,  84.99, 3.00, TRUE,  'Very Good',             'جيد جداً'),
  ('C',  65.00,  74.99, 2.00, TRUE,  'Good',                  'جيد'),
  ('D',  50.00,  64.99, 1.00, TRUE,  'Pass',                  'مقبول'),
  ('F',   0.00,  49.99, 0.00, FALSE, 'Fail',                  'راسب')
) AS v(band_label, min_score, max_score, gpa_point, is_passing, description_en, description_ar)
WHERE s.is_default = TRUE
  AND NOT EXISTS (
    SELECT 1 FROM grading_scale_bands b
    WHERE b.grading_scale_id = s.id AND b.band_label = v.band_label
  );
