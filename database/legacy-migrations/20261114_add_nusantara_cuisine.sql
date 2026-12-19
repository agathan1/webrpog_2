-- Back up the database before applying this migration.
CREATE TABLE IF NOT EXISTS kuliner_wilayah (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 slug VARCHAR(50) NOT NULL UNIQUE,
 nama VARCHAR(100) NOT NULL UNIQUE,
 urutan SMALLINT UNSIGNED NOT NULL DEFAULT 0
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS kategori_kuliner (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 slug VARCHAR(50) NOT NULL UNIQUE,
 nama VARCHAR(80) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS resep_kuliner (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 slug VARCHAR(180) NOT NULL UNIQUE,
 nama VARCHAR(160) NOT NULL,
 wilayah_id BIGINT UNSIGNED NOT NULL,
 daerah_asal VARCHAR(120) NOT NULL,
 kategori_id BIGINT UNSIGNED NOT NULL,
 cerita TEXT NULL,
 image_path VARCHAR(255) NULL,
 is_popular TINYINT(1) NOT NULL DEFAULT 0,
 waktu_menit SMALLINT UNSIGNED NOT NULL DEFAULT 60,
 porsi SMALLINT UNSIGNED NOT NULL DEFAULT 4,
 status ENUM('draft','published','archived') NOT NULL DEFAULT 'draft',
 user_id BIGINT UNSIGNED NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY (wilayah_id) REFERENCES kuliner_wilayah(id),
 FOREIGN KEY (kategori_id) REFERENCES kategori_kuliner(id),
 FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
 INDEX idx_resep_kuliner_publik(wilayah_id,status,kategori_id),
 INDEX idx_resep_kuliner_nama(nama)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS bahan_resep_kuliner (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 resep_id BIGINT UNSIGNED NOT NULL,
 nama VARCHAR(140) NOT NULL,
 jumlah DECIMAL(12,3) NOT NULL,
 satuan VARCHAR(40) NOT NULL,
 produk_id BIGINT UNSIGNED NULL,
 urutan SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 FOREIGN KEY (resep_id) REFERENCES resep_kuliner(id) ON DELETE CASCADE,
 FOREIGN KEY (produk_id) REFERENCES produk(id) ON DELETE SET NULL,
 INDEX idx_bahan_resep(resep_id,urutan),
 INDEX idx_bahan_produk(produk_id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS langkah_resep_kuliner (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 resep_id BIGINT UNSIGNED NOT NULL,
 isi TEXT NOT NULL,
 urutan SMALLINT UNSIGNED NOT NULL DEFAULT 0,
 FOREIGN KEY (resep_id) REFERENCES resep_kuliner(id) ON DELETE CASCADE,
 INDEX idx_langkah_resep(resep_id,urutan)
) ENGINE=InnoDB;

INSERT IGNORE INTO kuliner_wilayah(slug,nama,urutan) VALUES
 ('sumatra','Sumatra',1),
 ('jawa','Jawa',2),
 ('kalimantan','Kalimantan',3),
 ('sulawesi','Sulawesi',4),
 ('bali-nusa-tenggara','Bali & Nusa Tenggara',5),
 ('maluku','Maluku',6),
 ('papua','Papua',7);

INSERT IGNORE INTO kategori_kuliner(slug,nama) VALUES
 ('hidangan-utama','Hidangan utama'),
 ('sup-dan-soto','Sup & soto'),
 ('kue-dan-camilan','Kue & camilan'),
 ('olahan-ikan','Olahan ikan'),
 ('minuman','Minuman');

INSERT IGNORE INTO resep_kuliner(slug,nama,wilayah_id,daerah_asal,kategori_id,cerita,waktu_menit,porsi,status) VALUES
 ('rendang','Rendang',(SELECT id FROM kuliner_wilayah WHERE slug='sumatra'),'Sumatera Barat',(SELECT id FROM kategori_kuliner WHERE slug='hidangan-utama'),'Daging sapi dimasak perlahan bersama santan dan rempah hingga bumbunya pekat, kaya rasa, dan tahan lama.',240,6,'published'),
 ('pempek','Pempek',(SELECT id FROM kuliner_wilayah WHERE slug='sumatra'),'Sumatera Selatan',(SELECT id FROM kategori_kuliner WHERE slug='olahan-ikan'),'Olahan ikan dan sagu khas Palembang yang disajikan dengan kuah cuko bercita rasa asam, manis, dan pedas.',90,5,'published'),
 ('mie-aceh','Mie Aceh',(SELECT id FROM kuliner_wilayah WHERE slug='sumatra'),'Aceh',(SELECT id FROM kategori_kuliner WHERE slug='hidangan-utama'),'Mi berbumbu rempah khas Aceh dengan rasa gurih dan hangat, bisa disajikan goreng maupun berkuah.',45,4,'published'),
 ('bika-ambon','Bika Ambon',(SELECT id FROM kuliner_wilayah WHERE slug='sumatra'),'Medan, Sumatera Utara',(SELECT id FROM kategori_kuliner WHERE slug='kue-dan-camilan'),'Kue berongga dengan aroma serai dan daun jeruk yang populer sebagai oleh-oleh Medan.',100,8,'published'),
 ('gulai-ikan-patin','Gulai Ikan Patin',(SELECT id FROM kuliner_wilayah WHERE slug='sumatra'),'Jambi',(SELECT id FROM kategori_kuliner WHERE slug='olahan-ikan'),'Ikan patin dimasak dalam kuah santan berbumbu yang gurih dan harum.',50,4,'published'),
 ('gudeg','Gudeg',(SELECT id FROM kuliner_wilayah WHERE slug='jawa'),'Yogyakarta',(SELECT id FROM kategori_kuliner WHERE slug='hidangan-utama'),'Nangka muda dimasak perlahan dengan santan dan gula aren hingga berwarna cokelat, biasanya disajikan dengan krecek.',180,6,'published'),
 ('rawon','Rawon',(SELECT id FROM kuliner_wilayah WHERE slug='jawa'),'Jawa Timur',(SELECT id FROM kategori_kuliner WHERE slug='sup-dan-soto'),'Sup daging berkuah gelap dari kluwek, disajikan dengan nasi dan pelengkap segar.',120,5,'published'),
 ('kerak-telor','Kerak Telor',(SELECT id FROM kuliner_wilayah WHERE slug='jawa'),'Jakarta',(SELECT id FROM kategori_kuliner WHERE slug='kue-dan-camilan'),'Jajanan Betawi berbahan ketan dan telur yang dimasak hingga bagian bawahnya garing.',35,2,'published'),
 ('lumpia-semarang','Lumpia Semarang',(SELECT id FROM kuliner_wilayah WHERE slug='jawa'),'Semarang, Jawa Tengah',(SELECT id FROM kategori_kuliner WHERE slug='kue-dan-camilan'),'Lumpia berisi rebung berbumbu yang memadukan pengaruh kuliner Jawa dan Tionghoa.',75,5,'published'),
 ('soto-betawi','Soto Betawi',(SELECT id FROM kuliner_wilayah WHERE slug='jawa'),'Jakarta',(SELECT id FROM kategori_kuliner WHERE slug='sup-dan-soto'),'Soto berkuah santan dan susu dengan isian daging sapi serta aroma rempah yang lembut.',90,5,'published'),
 ('soto-banjar','Soto Banjar',(SELECT id FROM kuliner_wilayah WHERE slug='kalimantan'),'Kalimantan Selatan',(SELECT id FROM kategori_kuliner WHERE slug='sup-dan-soto'),'Soto ayam beraroma kayu manis dan cengkih yang lazim disajikan bersama ketupat.',75,5,'published'),
 ('ketupat-kandangan','Ketupat Kandangan',(SELECT id FROM kuliner_wilayah WHERE slug='kalimantan'),'Kandangan, Kalimantan Selatan',(SELECT id FROM kategori_kuliner WHERE slug='olahan-ikan'),'Ketupat beras yang disantap dengan ikan haruan bakar dan kuah santan gurih.',90,4,'published'),
 ('juhu-singkah','Juhu Singkah',(SELECT id FROM kuliner_wilayah WHERE slug='kalimantan'),'Kalimantan Tengah',(SELECT id FROM kategori_kuliner WHERE slug='sup-dan-soto'),'Sayur rotan muda khas Dayak yang dimasak bersama ikan dan bumbu segar.',60,4,'published'),
 ('coto-makassar','Coto Makassar',(SELECT id FROM kuliner_wilayah WHERE slug='sulawesi'),'Sulawesi Selatan',(SELECT id FROM kategori_kuliner WHERE slug='sup-dan-soto'),'Sup daging dan jeroan dengan kuah rempah serta kacang tanah, disajikan dengan burasa atau ketupat.',150,6,'published'),
 ('konro','Konro',(SELECT id FROM kuliner_wilayah WHERE slug='sulawesi'),'Sulawesi Selatan',(SELECT id FROM kategori_kuliner WHERE slug='sup-dan-soto'),'Iga sapi dimasak dengan kluwek dan rempah hingga empuk, lalu disajikan sebagai sup atau dibakar.',150,5,'published'),
 ('tinutuan','Tinutuan',(SELECT id FROM kuliner_wilayah WHERE slug='sulawesi'),'Manado, Sulawesi Utara',(SELECT id FROM kategori_kuliner WHERE slug='hidangan-utama'),'Bubur Manado berisi beragam sayuran, labu, dan jagung yang disantap hangat.',60,5,'published'),
 ('pallubasa','Pallubasa',(SELECT id FROM kuliner_wilayah WHERE slug='sulawesi'),'Sulawesi Selatan',(SELECT id FROM kategori_kuliner WHERE slug='sup-dan-soto'),'Sup daging berbumbu rempah khas Makassar, sering disajikan bersama taburan kelapa sangrai.',135,5,'published'),
 ('ayam-betutu','Ayam Betutu',(SELECT id FROM kuliner_wilayah WHERE slug='bali-nusa-tenggara'),'Bali',(SELECT id FROM kategori_kuliner WHERE slug='hidangan-utama'),'Ayam berbumbu base genep yang dimasak perlahan hingga bumbu meresap dan dagingnya empuk.',180,6,'published'),
 ('sate-rembiga','Sate Rembiga',(SELECT id FROM kuliner_wilayah WHERE slug='bali-nusa-tenggara'),'Mataram, Nusa Tenggara Barat',(SELECT id FROM kategori_kuliner WHERE slug='hidangan-utama'),'Sate sapi Lombok dengan bumbu cabai dan rempah yang meresap sebelum dibakar.',60,4,'published'),
 ('sei-sapi','Se’i Sapi',(SELECT id FROM kuliner_wilayah WHERE slug='bali-nusa-tenggara'),'Kupang, Nusa Tenggara Timur',(SELECT id FROM kategori_kuliner WHERE slug='hidangan-utama'),'Daging sapi iris yang diasap perlahan dengan kayu kusambi hingga harum.',210,5,'published'),
 ('papeda-maluku','Papeda Kuah Ikan',(SELECT id FROM kuliner_wilayah WHERE slug='maluku'),'Maluku',(SELECT id FROM kategori_kuliner WHERE slug='olahan-ikan'),'Papeda sagu bertekstur kenyal yang disantap bersama kuah ikan berbumbu kunyit.',60,4,'published'),
 ('ikan-kuah-pala-banda','Ikan Kuah Pala Banda',(SELECT id FROM kuliner_wilayah WHERE slug='maluku'),'Kepulauan Banda, Maluku',(SELECT id FROM kategori_kuliner WHERE slug='olahan-ikan'),'Ikan segar dimasak dengan pala Banda yang aromatik, jeruk, dan bumbu sederhana.',50,4,'published'),
 ('papeda-papua','Papeda',(SELECT id FROM kuliner_wilayah WHERE slug='papua'),'Papua',(SELECT id FROM kategori_kuliner WHERE slug='olahan-ikan'),'Bubur sagu khas Papua dengan tekstur kenyal, biasa disantap bersama ikan kuah kuning.',40,4,'published'),
 ('ikan-bakar-manokwari','Ikan Bakar Manokwari',(SELECT id FROM kuliner_wilayah WHERE slug='papua'),'Manokwari, Papua Barat',(SELECT id FROM kategori_kuliner WHERE slug='olahan-ikan'),'Ikan bakar dengan sambal mentah pedas dari cabai dan bawang yang ditaburkan di atasnya.',45,4,'published');

UPDATE resep_kuliner SET is_popular=1 WHERE slug IN ('rendang','gudeg','pempek','ayam-betutu','tinutuan');

INSERT INTO bahan_resep_kuliner(resep_id,nama,jumlah,satuan,urutan)
SELECT r.id,s.nama,s.jumlah,s.satuan,s.urutan
FROM (
 SELECT 'rendang' slug,'Daging sapi' nama,1000 jumlah,'gram' satuan,1 urutan UNION ALL SELECT 'rendang','Santan kental',1000,'ml',2 UNION ALL SELECT 'rendang','Cabai merah',150,'gram',3 UNION ALL SELECT 'rendang','Bawang merah',120,'gram',4 UNION ALL SELECT 'rendang','Lengkuas',50,'gram',5
 UNION ALL SELECT 'pempek','Ikan tenggiri giling',500,'gram',1 UNION ALL SELECT 'pempek','Tepung sagu',350,'gram',2 UNION ALL SELECT 'pempek','Telur',2,'butir',3 UNION ALL SELECT 'pempek','Gula merah',100,'gram',4
 UNION ALL SELECT 'mie-aceh','Mi kuning',500,'gram',1 UNION ALL SELECT 'mie-aceh','Daging sapi',250,'gram',2 UNION ALL SELECT 'mie-aceh','Cabai merah',60,'gram',3 UNION ALL SELECT 'mie-aceh','Bawang merah',60,'gram',4
 UNION ALL SELECT 'bika-ambon','Tepung tapioka',250,'gram',1 UNION ALL SELECT 'bika-ambon','Telur',4,'butir',2 UNION ALL SELECT 'bika-ambon','Santan',300,'ml',3 UNION ALL SELECT 'bika-ambon','Gula pasir',200,'gram',4
 UNION ALL SELECT 'gulai-ikan-patin','Ikan patin',800,'gram',1 UNION ALL SELECT 'gulai-ikan-patin','Santan',500,'ml',2 UNION ALL SELECT 'gulai-ikan-patin','Cabai merah',50,'gram',3 UNION ALL SELECT 'gulai-ikan-patin','Kunyit',20,'gram',4
 UNION ALL SELECT 'gudeg','Nangka muda',1000,'gram',1 UNION ALL SELECT 'gudeg','Santan',1000,'ml',2 UNION ALL SELECT 'gudeg','Gula merah',150,'gram',3 UNION ALL SELECT 'gudeg','Bawang merah',80,'gram',4
 UNION ALL SELECT 'rawon','Daging sapi',750,'gram',1 UNION ALL SELECT 'rawon','Kluwek',5,'buah',2 UNION ALL SELECT 'rawon','Bawang merah',80,'gram',3 UNION ALL SELECT 'rawon','Serai',2,'batang',4
 UNION ALL SELECT 'kerak-telor','Beras ketan',200,'gram',1 UNION ALL SELECT 'kerak-telor','Telur',2,'butir',2 UNION ALL SELECT 'kerak-telor','Kelapa parut',100,'gram',3 UNION ALL SELECT 'kerak-telor','Bawang merah',30,'gram',4
 UNION ALL SELECT 'lumpia-semarang','Rebung',400,'gram',1 UNION ALL SELECT 'lumpia-semarang','Kulit lumpia',10,'lembar',2 UNION ALL SELECT 'lumpia-semarang','Telur',2,'butir',3 UNION ALL SELECT 'lumpia-semarang','Bawang putih',30,'gram',4
 UNION ALL SELECT 'soto-betawi','Daging sapi',600,'gram',1 UNION ALL SELECT 'soto-betawi','Santan',500,'ml',2 UNION ALL SELECT 'soto-betawi','Susu cair',250,'ml',3 UNION ALL SELECT 'soto-betawi','Kentang',300,'gram',4
 UNION ALL SELECT 'soto-banjar','Ayam',800,'gram',1 UNION ALL SELECT 'soto-banjar','Bawang merah',80,'gram',2 UNION ALL SELECT 'soto-banjar','Kayu manis',2,'batang',3 UNION ALL SELECT 'soto-banjar','Telur',4,'butir',4
 UNION ALL SELECT 'ketupat-kandangan','Ikan haruan',600,'gram',1 UNION ALL SELECT 'ketupat-kandangan','Beras',400,'gram',2 UNION ALL SELECT 'ketupat-kandangan','Santan',500,'ml',3 UNION ALL SELECT 'ketupat-kandangan','Bawang merah',60,'gram',4
 UNION ALL SELECT 'juhu-singkah','Rotan muda',500,'gram',1 UNION ALL SELECT 'juhu-singkah','Ikan sungai',400,'gram',2 UNION ALL SELECT 'juhu-singkah','Serai',2,'batang',3 UNION ALL SELECT 'juhu-singkah','Cabai rawit',30,'gram',4
 UNION ALL SELECT 'coto-makassar','Daging sapi',700,'gram',1 UNION ALL SELECT 'coto-makassar','Jeroan sapi',300,'gram',2 UNION ALL SELECT 'coto-makassar','Kacang tanah',150,'gram',3 UNION ALL SELECT 'coto-makassar','Bawang putih',60,'gram',4
 UNION ALL SELECT 'konro','Iga sapi',1000,'gram',1 UNION ALL SELECT 'konro','Kluwek',4,'buah',2 UNION ALL SELECT 'konro','Bawang merah',100,'gram',3 UNION ALL SELECT 'konro','Ketumbar',20,'gram',4
 UNION ALL SELECT 'tinutuan','Beras',250,'gram',1 UNION ALL SELECT 'tinutuan','Labu kuning',300,'gram',2 UNION ALL SELECT 'tinutuan','Jagung manis',2,'buah',3 UNION ALL SELECT 'tinutuan','Bayam',100,'gram',4
 UNION ALL SELECT 'pallubasa','Daging sapi',700,'gram',1 UNION ALL SELECT 'pallubasa','Kelapa parut',100,'gram',2 UNION ALL SELECT 'pallubasa','Bawang merah',80,'gram',3 UNION ALL SELECT 'pallubasa','Ketumbar',15,'gram',4
 UNION ALL SELECT 'ayam-betutu','Ayam utuh',1,'ekor',1 UNION ALL SELECT 'ayam-betutu','Cabai merah',100,'gram',2 UNION ALL SELECT 'ayam-betutu','Bawang merah',100,'gram',3 UNION ALL SELECT 'ayam-betutu','Kunyit',30,'gram',4
 UNION ALL SELECT 'sate-rembiga','Daging sapi',700,'gram',1 UNION ALL SELECT 'sate-rembiga','Cabai merah',100,'gram',2 UNION ALL SELECT 'sate-rembiga','Bawang putih',50,'gram',3 UNION ALL SELECT 'sate-rembiga','Gula merah',60,'gram',4
 UNION ALL SELECT 'sei-sapi','Daging sapi',1000,'gram',1 UNION ALL SELECT 'sei-sapi','Bawang putih',40,'gram',2 UNION ALL SELECT 'sei-sapi','Garam',20,'gram',3 UNION ALL SELECT 'sei-sapi','Cabai rawit',40,'gram',4
 UNION ALL SELECT 'papeda-maluku','Tepung sagu',300,'gram',1 UNION ALL SELECT 'papeda-maluku','Ikan kakap',500,'gram',2 UNION ALL SELECT 'papeda-maluku','Kunyit',25,'gram',3 UNION ALL SELECT 'papeda-maluku','Jeruk nipis',2,'buah',4
 UNION ALL SELECT 'ikan-kuah-pala-banda','Ikan kakap',700,'gram',1 UNION ALL SELECT 'ikan-kuah-pala-banda','Pala',1,'buah',2 UNION ALL SELECT 'ikan-kuah-pala-banda','Bawang merah',60,'gram',3 UNION ALL SELECT 'ikan-kuah-pala-banda','Jeruk nipis',2,'buah',4
 UNION ALL SELECT 'papeda-papua','Tepung sagu',300,'gram',1 UNION ALL SELECT 'papeda-papua','Ikan tongkol',500,'gram',2 UNION ALL SELECT 'papeda-papua','Kunyit',25,'gram',3 UNION ALL SELECT 'papeda-papua','Tomat',2,'buah',4
 UNION ALL SELECT 'ikan-bakar-manokwari','Ikan tongkol',800,'gram',1 UNION ALL SELECT 'ikan-bakar-manokwari','Cabai rawit',80,'gram',2 UNION ALL SELECT 'ikan-bakar-manokwari','Bawang merah',100,'gram',3 UNION ALL SELECT 'ikan-bakar-manokwari','Jeruk nipis',2,'buah',4
) s JOIN resep_kuliner r ON r.slug=s.slug
WHERE NOT EXISTS (SELECT 1 FROM bahan_resep_kuliner existing WHERE existing.resep_id=r.id);

INSERT INTO langkah_resep_kuliner(resep_id,isi,urutan)
SELECT r.id,s.isi,s.urutan
FROM (
 SELECT 'rendang' slug,'Haluskan bumbu, lalu tumis hingga harum. Masukkan daging dan aduk sampai permukaannya berubah warna.' isi,1 urutan UNION ALL SELECT 'rendang','Tuangkan santan dan masak dengan api kecil sambil diaduk berkala hingga bumbu pekat dan daging empuk.',2
 UNION ALL SELECT 'pempek','Campur ikan dengan bumbu dan air dingin, lalu masukkan tepung sagu sedikit demi sedikit hingga adonan dapat dibentuk.',1 UNION ALL SELECT 'pempek','Bentuk adonan, rebus sampai mengapung, tiriskan, lalu goreng atau sajikan dengan kuah cuko.',2
 UNION ALL SELECT 'mie-aceh','Haluskan bumbu dan tumis hingga harum. Masukkan daging, aduk hingga matang dan bumbu meresap.',1 UNION ALL SELECT 'mie-aceh','Tambahkan mi dan sedikit air atau kaldu. Masak sambil diaduk hingga matang, lalu sajikan dengan pelengkap.',2
 UNION ALL SELECT 'bika-ambon','Aktifkan ragi, lalu campurkan bahan kering, santan, telur, dan larutan ragi hingga adonan licin.',1 UNION ALL SELECT 'bika-ambon','Diamkan adonan hingga berbuih, tuang ke loyang, lalu panggang hingga matang dan berongga.',2
 UNION ALL SELECT 'gulai-ikan-patin','Haluskan bumbu dan tumis bersama serai sampai harum. Tuangkan santan dan masak hingga mendidih perlahan.',1 UNION ALL SELECT 'gulai-ikan-patin','Masukkan ikan patin, kecilkan api, lalu masak sampai ikan matang dan kuah berbumbu.',2
 UNION ALL SELECT 'gudeg','Rebus nangka muda bersama bumbu, santan, dan gula merah dalam panci tertutup.',1 UNION ALL SELECT 'gudeg','Masak dengan api kecil hingga nangka empuk, berwarna cokelat, dan bumbu meresap.',2
 UNION ALL SELECT 'rawon','Rebus daging hingga empuk dan simpan kaldunya. Tumis bumbu halus bersama kluwek hingga harum.',1 UNION ALL SELECT 'rawon','Masukkan tumisan ke dalam kaldu, bumbui secukupnya, lalu masak perlahan sampai meresap.',2
 UNION ALL SELECT 'kerak-telor','Rendam beras ketan, lalu masak bersama telur dan bumbu di wajan kecil hingga bagian bawahnya garing.',1 UNION ALL SELECT 'kerak-telor','Balik wajan menghadap bara sampai permukaan matang. Sajikan dengan kelapa sangrai.',2
 UNION ALL SELECT 'lumpia-semarang','Tumis bawang dan rebung hingga harum serta cukup kering. Tambahkan telur dan bumbu, lalu dinginkan.',1 UNION ALL SELECT 'lumpia-semarang','Isi kulit lumpia dengan tumisan, gulung rapat, lalu goreng hingga keemasan.',2
 UNION ALL SELECT 'soto-betawi','Rebus daging hingga empuk. Tumis bumbu rempah sampai harum dan masukkan ke dalam kaldu.',1 UNION ALL SELECT 'soto-betawi','Tuangkan santan dan susu, masak dengan api kecil sambil diaduk. Sajikan bersama daging dan pelengkap.',2
 UNION ALL SELECT 'soto-banjar','Rebus ayam hingga matang, angkat lalu suwir. Tumis bumbu dan rempah sampai harum.',1 UNION ALL SELECT 'soto-banjar','Masukkan bumbu ke kaldu ayam, koreksi rasa, lalu sajikan bersama suwiran ayam dan pelengkap.',2
 UNION ALL SELECT 'ketupat-kandangan','Masak beras dalam anyaman ketupat hingga padat dan matang. Bakar ikan haruan sampai harum.',1 UNION ALL SELECT 'ketupat-kandangan','Masak santan dengan bumbu hingga gurih, lalu sajikan bersama ketupat dan ikan bakar.',2
 UNION ALL SELECT 'juhu-singkah','Bersihkan rotan muda dan potong sesuai selera. Rebus bersama bumbu dan serai hingga mulai lunak.',1 UNION ALL SELECT 'juhu-singkah','Masukkan ikan dan masak perlahan sampai matang. Sesuaikan rasa sebelum disajikan.',2
 UNION ALL SELECT 'coto-makassar','Rebus daging dan jeroan hingga empuk. Sangrai kacang, haluskan bersama bumbu, lalu tumis sampai harum.',1 UNION ALL SELECT 'coto-makassar','Masukkan bumbu ke dalam kaldu, masak hingga rasa menyatu, lalu sajikan dengan pelengkap.',2
 UNION ALL SELECT 'konro','Rebus iga bersama bumbu hingga empuk. Haluskan kluwek dan rempah, lalu tumis sampai harum.',1 UNION ALL SELECT 'konro','Campurkan bumbu ke dalam kaldu iga dan masak perlahan hingga pekat. Sajikan panas.',2
 UNION ALL SELECT 'tinutuan','Masak beras dengan air hingga menjadi bubur. Masukkan labu dan jagung sampai lunak.',1 UNION ALL SELECT 'tinutuan','Tambahkan sayuran menjelang matang, aduk perlahan, lalu bumbui dan sajikan hangat.',2
 UNION ALL SELECT 'pallubasa','Rebus daging sampai empuk dan sisihkan kaldunya. Sangrai kelapa hingga kecokelatan lalu haluskan bersama bumbu.',1 UNION ALL SELECT 'pallubasa','Masukkan bumbu dan kelapa ke kaldu, masak hingga harum dan sajikan bersama daging.',2
 UNION ALL SELECT 'ayam-betutu','Haluskan bumbu, balurkan merata pada ayam hingga bagian dalam, lalu diamkan agar meresap.',1 UNION ALL SELECT 'ayam-betutu','Bungkus ayam dan masak perlahan hingga empuk serta matang sampai ke dalam.',2
 UNION ALL SELECT 'sate-rembiga','Potong daging, lumuri dengan bumbu halus, lalu diamkan hingga bumbu meresap.',1 UNION ALL SELECT 'sate-rembiga','Tusuk daging dan bakar sambil dibolak-balik hingga matang. Sajikan hangat.',2
 UNION ALL SELECT 'sei-sapi','Bumbui daging tipis dengan garam dan bawang putih, lalu diamkan sebentar.',1 UNION ALL SELECT 'sei-sapi','Asap daging dengan panas tidak langsung hingga matang dan harum. Iris tipis sebelum disajikan.',2
 UNION ALL SELECT 'papeda-maluku','Larutkan sagu dengan sedikit air dingin. Tuangkan air panas sambil diaduk hingga bening dan kenyal.',1 UNION ALL SELECT 'papeda-maluku','Masak ikan dalam kuah kunyit berbumbu hingga matang, lalu sajikan bersama papeda.',2
 UNION ALL SELECT 'ikan-kuah-pala-banda','Bersihkan ikan dan lumuri dengan jeruk nipis. Tumis bawang dan pala hingga harum.',1 UNION ALL SELECT 'ikan-kuah-pala-banda','Tambahkan air dan ikan, masak sampai matang, lalu koreksi rasa kuah.',2
 UNION ALL SELECT 'papeda-papua','Larutkan sagu dengan air, lalu tuangkan air mendidih sambil diaduk sampai kental dan bening.',1 UNION ALL SELECT 'papeda-papua','Masak ikan bersama kunyit dan tomat hingga menjadi kuah matang, lalu hidangkan bersama papeda.',2
 UNION ALL SELECT 'ikan-bakar-manokwari','Bersihkan ikan, beri perasan jeruk nipis dan garam, lalu diamkan beberapa menit.',1 UNION ALL SELECT 'ikan-bakar-manokwari','Bakar ikan hingga matang. Campur cabai dan bawang mentah, lalu taburkan di atas ikan.',2
) s JOIN resep_kuliner r ON r.slug=s.slug
WHERE NOT EXISTS (SELECT 1 FROM langkah_resep_kuliner existing WHERE existing.resep_id=r.id);
