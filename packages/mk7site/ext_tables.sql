#
# Anmeldungen zu Terminen — pid = Termin-Seite (Export: Listenmodul → CSV)
#
CREATE TABLE tx_mk7site_registration (
	event_title varchar(255) DEFAULT '' NOT NULL,
	event_start int(11) DEFAULT '0' NOT NULL,
	first_name varchar(255) DEFAULT '' NOT NULL,
	last_name varchar(255) DEFAULT '' NOT NULL,
	email varchar(255) DEFAULT '' NOT NULL,
	organisation varchar(255) DEFAULT '' NOT NULL,
	market varchar(64) DEFAULT '' NOT NULL,
	message text,
	source varchar(255) DEFAULT '' NOT NULL,
	newsletter tinyint(1) unsigned DEFAULT '0' NOT NULL,
	payload text
);

#
# Case-Einreichungen (QR-Code vor Ort, mobil)
#
CREATE TABLE tx_mk7site_submission (
	title varchar(255) DEFAULT '' NOT NULL,
	name varchar(255) DEFAULT '' NOT NULL,
	email varchar(255) DEFAULT '' NOT NULL,
	organisation varchar(255) DEFAULT '' NOT NULL,
	place varchar(255) DEFAULT '' NOT NULL,
	market varchar(64) DEFAULT '' NOT NULL,
	region varchar(64) DEFAULT '' NOT NULL,
	description text,
	link varchar(1024) DEFAULT '' NOT NULL,
	channel varchar(64) DEFAULT '' NOT NULL,
	attachment int(11) unsigned DEFAULT '0' NOT NULL,
	source varchar(255) DEFAULT '' NOT NULL,
	status varchar(32) DEFAULT 'neu' NOT NULL,
	note text,
	payload text
);

#
# Newsletter — lokales Double-Opt-in, falls keine externe Versandlösung angebunden ist
#
CREATE TABLE tx_mk7site_newsletter (
	email varchar(255) DEFAULT '' NOT NULL,
	name varchar(255) DEFAULT '' NOT NULL,
	token varchar(64) DEFAULT '' NOT NULL,
	confirmed tinyint(1) unsigned DEFAULT '0' NOT NULL,
	confirmed_at int(11) DEFAULT '0' NOT NULL,
	source varchar(255) DEFAULT '' NOT NULL,
	forwarded tinyint(1) unsigned DEFAULT '0' NOT NULL,
	KEY token (token)
);

#
# tt_content: kurze Textfelder der Content Blocks als TEXT statt VARCHAR(255),
# sonst reißt tt_content das MySQL-Zeilenlimit von 64 KB (Fehler 1118).
#
CREATE TABLE tt_content (
	mk7_label text,
	mk7_link_label text,
	mk7_link2_label text,
	mk7_reg_note text,
	mk7_org text,
	mk7_place text,
	mk7_maker text,
	mk7_author text,
	mk7_role text,
	mk7_date_text text,
	mk7_kicker text,
	mk7_title text
);
