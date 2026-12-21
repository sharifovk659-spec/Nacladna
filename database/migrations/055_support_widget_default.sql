-- Support widget: the owner chose variant 12 (Paper Plane Journey) as the initial one. INSERT IGNORE never overrides a
-- value a Super Admin has already saved. The code default (no row) stays 11.
INSERT IGNORE INTO platform_settings (skey, svalue) VALUES ('support_widget_variant', '12');
