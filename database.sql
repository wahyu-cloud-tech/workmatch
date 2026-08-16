-- phpMyAdmin SQL Dump
-- version 5.2.1deb3
-- https://www.phpmyadmin.net/
--
-- Host: localhost:3306
-- Versi PHP: 8.3.6

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";


/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

--
-- Database: `workmatch`
--

-- --------------------------------------------------------

--
-- Struktur dari tabel `lowongan`
--

CREATE TABLE `lowongan` (
  `id` int UNSIGNED NOT NULL,
  `perusahaan_id` int UNSIGNED NOT NULL,
  `created_by` int UNSIGNED DEFAULT NULL,
  `judul` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `lokasi` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `deskripsi` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `kuota` tinyint UNSIGNED DEFAULT '5',
  `display_kuota` int DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `lowongan`
--

INSERT INTO `lowongan` (`id`, `perusahaan_id`, `created_by`, `judul`, `lokasi`, `deskripsi`, `kuota`, `display_kuota`, `created_at`, `updated_at`) VALUES
(1, 1, 2, 'Backend Engineer', 'Jakarta', 'API & microservices', 3, NULL, '2026-04-26 10:49:48', '2026-04-26 10:49:48'),
(2, 2, 3, 'UI Designer', 'Bandung', 'Design UI/UX', 2, NULL, '2026-04-26 10:49:48', '2026-04-26 10:49:48'),
(3, 3, 4, 'Data Analyst', 'Surabaya', 'Data processing', 3, NULL, '2026-04-26 10:49:48', '2026-04-26 10:49:48'),
(4, 4, 5, 'Marketing', 'Remote', 'Digital ads', 4, NULL, '2026-04-26 10:49:48', '2026-04-26 10:49:48'),
(5, 5, 6, 'IT Support', 'Jakarta', 'Maintain system', 2, NULL, '2026-04-26 10:49:48', '2026-04-26 10:49:48'),
(6, 6, 7, 'Enginer Mesin', 'Tanggrang', 'Mampu Mengerjakan Panel', 2, NULL, '2026-06-20 07:33:56', '2026-06-20 07:33:56');

-- --------------------------------------------------------

--
-- Struktur dari tabel `perusahaan`
--

CREATE TABLE `perusahaan` (
  `id` int UNSIGNED NOT NULL,
  `nama` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `alamat` text COLLATE utf8mb4_unicode_ci,
  `telepon` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `email` varchar(191) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `perusahaan`
--

INSERT INTO `perusahaan` (`id`, `nama`, `alamat`, `telepon`, `email`, `created_at`, `updated_at`) VALUES
(1, 'TechCorp Indonesia', 'Jakarta', '021111111', 'info@techcorp.id', '2026-04-26 10:49:48', '2026-04-26 10:49:48'),
(2, 'Kreativa Studio', 'Bandung', '022222222', 'hello@kreativa.id', '2026-04-26 10:49:48', '2026-04-26 10:49:48'),
(3, 'Fintech Nusantara', 'Surabaya', '031333333', 'contact@fintech.id', '2026-04-26 10:49:48', '2026-04-26 10:49:48'),
(4, 'GrowthHub Agency', 'Remote', '081234567', 'team@growthhub.id', '2026-04-26 10:49:48', '2026-04-26 10:49:48'),
(5, 'HIGHTECT', 'Jakarta', '081298765', 'hightect@mail.com', '2026-04-26 10:49:48', '2026-04-26 10:49:48'),
(6, 'Kecap Bango', 'Jakarta Selatan', '0812345678', 'Kecap_Bango@kecapbango.com', '2026-06-20 07:29:57', '2026-06-20 07:29:57');

-- --------------------------------------------------------

--
-- Struktur dari tabel `seleksi`
--

CREATE TABLE `seleksi` (
  `id` int UNSIGNED NOT NULL,
  `lowongan_id` int UNSIGNED NOT NULL,
  `processed_by` int UNSIGNED DEFAULT NULL,
  `nama_pelamar` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email_pelamar` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `no_hp` varchar(20) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `pendidikan` varchar(50) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `status` enum('menunggu','diterima','ditolak') COLLATE utf8mb4_unicode_ci DEFAULT 'menunggu',
  `pesan_pengantar` text COLLATE utf8mb4_unicode_ci NOT NULL,
  `cv_file` varchar(255) COLLATE utf8mb4_unicode_ci DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `seleksi`
--

INSERT INTO `seleksi` (`id`, `lowongan_id`, `processed_by`, `nama_pelamar`, `email_pelamar`, `no_hp`, `pendidikan`, `status`, `pesan_pengantar`, `cv_file`, `created_at`, `updated_at`) VALUES
(1, 1, 1, 'Andi', 'andi@mail.com', '0811', 'S1', 'ditolak', 'Backend dev', 'cv/1.pdf', '2026-04-26 10:49:48', '2026-04-27 19:19:28'),
(2, 1, 1, 'Budi', 'budi@mail.com', '0812', 'S1', 'diterima', 'Laravel dev', 'cv/2.pdf', '2026-04-26 10:49:48', '2026-04-26 10:49:48'),
(3, 1, 2, 'Caca', 'caca@mail.com', '0813', 'D3', 'diterima', 'Junior', 'cv/3.pdf', '2026-04-26 10:49:48', '2026-04-26 15:52:17'),
(4, 2, 1, 'Dedi', 'dedi@mail.com', '0814', 'S1', 'diterima', 'Designer', 'cv/4.pdf', '2026-04-26 10:49:48', '2026-04-26 15:42:59'),
(5, 2, 1, 'Eka', 'eka@mail.com', '0815', 'S1', 'diterima', 'Figma', 'cv/5.pdf', '2026-04-26 10:49:48', '2026-04-26 10:49:48'),
(6, 2, 1, 'Fani', 'fani@mail.com', '0816', 'SMA', 'ditolak', 'Basic UI', 'cv/6.pdf', '2026-04-26 10:49:48', '2026-04-26 10:49:48'),
(7, 3, NULL, 'Gilang', 'gilang@mail.com', '0817', 'S1', 'menunggu', 'Analyst', 'cv/7.pdf', '2026-04-26 10:49:48', '2026-04-26 10:49:48'),
(8, 3, 1, 'Hani', 'hani@mail.com', '0818', 'S1', 'diterima', 'SQL', 'cv/8.pdf', '2026-04-26 10:49:48', '2026-04-26 10:49:48'),
(9, 3, 1, 'Indra', 'indra@mail.com', '0819', 'D3', 'ditolak', 'Excel', 'cv/9.pdf', '2026-04-26 10:49:48', '2026-04-26 10:49:48'),
(10, 4, NULL, 'Joko', 'joko@mail.com', '0820', 'S1', 'menunggu', 'Marketing', 'cv/10.pdf', '2026-04-26 10:49:48', '2026-04-26 10:49:48'),
(11, 4, 1, 'Kiki', 'kiki@mail.com', '0821', 'S1', 'diterima', 'Ads', 'cv/11.pdf', '2026-04-26 10:49:48', '2026-04-26 10:49:48'),
(12, 4, 1, 'Lala', 'lala@mail.com', '0822', 'SMA', 'ditolak', 'Social', 'cv/12.pdf', '2026-04-26 10:49:48', '2026-04-26 10:49:48'),
(13, 5, NULL, 'Maman', 'maman@mail.com', '0823', 'S1', 'menunggu', 'IT Support', 'cv/13.pdf', '2026-04-26 10:49:48', '2026-04-26 10:49:48'),
(14, 5, 1, 'Nina', 'nina@mail.com', '0824', 'S1', 'diterima', 'Network', 'cv/14.pdf', '2026-04-26 10:49:48', '2026-04-26 10:49:48'),
(15, 5, 1, 'Oki', 'oki@mail.com', '0825', 'SMK', 'ditolak', 'Technician', 'cv/15.pdf', '2026-04-26 10:49:48', '2026-04-26 10:49:48'),
(16, 1, 2, 'Putu', 'putu@mail.com', '0826', 'S1', 'ditolak', 'Backend', 'cv/16.pdf', '2026-04-26 10:49:48', '2026-04-26 15:51:17'),
(17, 2, NULL, 'Qori', 'qori@mail.com', '0827', 'S1', 'menunggu', 'UI', 'cv/17.pdf', '2026-04-26 10:49:48', '2026-04-26 10:49:48'),
(18, 3, NULL, 'Rama', 'rama@mail.com', '0828', 'S1', 'menunggu', 'Data', 'cv/18.pdf', '2026-04-26 10:49:48', '2026-04-26 10:49:48'),
(19, 4, NULL, 'Sinta', 'sinta@mail.com', '0829', 'S1', 'menunggu', 'Marketing', 'cv/19.pdf', '2026-04-26 10:49:48', '2026-04-26 10:49:48'),
(20, 5, NULL, 'Tono', 'tono@mail.com', '0830', 'S1', 'menunggu', 'IT', 'cv/20.pdf', '2026-04-26 10:49:48', '2026-04-26 10:49:48'),
(21, 1, 2, 'Umar', 'umar@mail.com', '0831', 'S1', 'ditolak', 'Backend', 'cv/21.pdf', '2026-04-26 10:49:48', '2026-04-26 15:50:12'),
(22, 2, NULL, 'Vina', 'vina@mail.com', '0832', 'S1', 'menunggu', 'UI', 'cv/22.pdf', '2026-04-26 10:49:48', '2026-04-26 10:49:48'),
(23, 3, NULL, 'Wawan', 'wawan@mail.com', '0833', 'S1', 'menunggu', 'Data', 'cv/23.pdf', '2026-04-26 10:49:48', '2026-04-26 10:49:48'),
(24, 4, NULL, 'Xena', 'xena@mail.com', '0834', 'S1', 'menunggu', 'Marketing', 'cv/24.pdf', '2026-04-26 10:49:48', '2026-04-26 10:49:48'),
(25, 5, NULL, 'Yusuf', 'yusuf@mail.com', '0835', 'S1', 'menunggu', 'IT', 'cv/25.pdf', '2026-04-26 10:49:48', '2026-04-26 10:49:48'),
(26, 1, 2, 'Zaki', 'zaki@mail.com', '0836', 'S1', 'ditolak', 'Backend', 'cv/26.pdf', '2026-04-26 10:49:48', '2026-04-26 15:50:12'),
(27, 2, NULL, 'Ayu', 'ayu@mail.com', '0837', 'S1', 'menunggu', 'UI', 'cv/27.pdf', '2026-04-26 10:49:48', '2026-04-26 10:49:48'),
(28, 3, NULL, 'Bella', 'bella@mail.com', '0838', 'S1', 'menunggu', 'Data', 'cv/28.pdf', '2026-04-26 10:49:48', '2026-04-26 10:49:48'),
(29, 4, NULL, 'Cindy', 'cindy@mail.com', '0839', 'S1', 'menunggu', 'Marketing', 'cv/29.pdf', '2026-04-26 10:49:48', '2026-04-26 10:49:48'),
(30, 5, NULL, 'Doni', 'doni@mail.com', '0840', 'S1', 'menunggu', 'IT', 'cv/30.pdf', '2026-04-26 10:49:48', '2026-04-26 10:49:48'),
(32, 1, 1, 'Arif Rachman WIbowo', 'yugoalex3@gmail.com', '085814305659', 'SMA/SMK', 'diterima', 'lorem epsum blabla', 'uploads/cv/20260427_192000_659b637be98a_1.pdf', '2026-04-27 19:20:00', '2026-04-27 19:28:26'),
(33, 6, 7, 'Joe', 'Joe@example.com', '0812345678', 'S1', 'ditolak', 'test', 'uploads/cv/20260620_073523_75b5795680c4_6.pdf', '2026-06-20 07:35:23', '2026-06-20 07:37:06');

-- --------------------------------------------------------

--
-- Struktur dari tabel `user`
--

CREATE TABLE `user` (
  `id` int UNSIGNED NOT NULL,
  `name` varchar(150) COLLATE utf8mb4_unicode_ci NOT NULL,
  `email` varchar(191) COLLATE utf8mb4_unicode_ci NOT NULL,
  `password` varchar(255) COLLATE utf8mb4_unicode_ci NOT NULL,
  `role` enum('admin','admin_perusahaan','team_perusahaan') COLLATE utf8mb4_unicode_ci DEFAULT 'team_perusahaan',
  `perusahaan_id` int UNSIGNED DEFAULT NULL,
  `created_at` datetime DEFAULT CURRENT_TIMESTAMP,
  `updated_at` datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

--
-- Dumping data untuk tabel `user`
--

INSERT INTO `user` (`id`, `name`, `email`, `password`, `role`, `perusahaan_id`, `created_at`, `updated_at`) VALUES
(1, 'Admin', 'admin@example.com', '$2y$10$/jbV60kTqvWldBvHd5MH.Olp.7Uoop44kEcQ4SQWJtu0dWrPqN.fq', 'admin', NULL, '2026-04-26 10:49:48', '2026-04-26 12:21:30'),
(2, 'HR TechCorp', 'hr@techcorp.id', '$2y$10$/jbV60kTqvWldBvHd5MH.Olp.7Uoop44kEcQ4SQWJtu0dWrPqN.fq', 'admin_perusahaan', 1, '2026-04-26 10:49:48', '2026-04-26 11:50:19'),
(3, 'HR Kreativa', 'hr@kreativa.id', '$2y$10$/jbV60kTqvWldBvHd5MH.Olp.7Uoop44kEcQ4SQWJtu0dWrPqN.fq', 'admin_perusahaan', 2, '2026-04-26 10:49:48', '2026-04-26 10:57:01'),
(4, 'HR Fintech', 'hr@fintech.id', '$2y$10$/jbV60kTqvWldBvHd5MH.Olp.7Uoop44kEcQ4SQWJtu0dWrPqN.fq', 'admin_perusahaan', 3, '2026-04-26 10:49:48', '2026-04-26 10:57:03'),
(5, 'HR GrowthHub', 'hr@growthhub.id', '$2y$10$/jbV60kTqvWldBvHd5MH.Olp.7Uoop44kEcQ4SQWJtu0dWrPqN.fq', 'admin_perusahaan', 4, '2026-04-26 10:49:48', '2026-04-26 10:57:06'),
(6, 'HR HIGHTECT', 'hr@hightect.id', '$2y$10$/jbV60kTqvWldBvHd5MH.Olp.7Uoop44kEcQ4SQWJtu0dWrPqN.fq', 'admin_perusahaan', 5, '2026-04-26 10:49:48', '2026-04-26 10:57:08'),
(7, 'Admin_bango', 'Kecap_Bango@kecapbango.com', '$2y$10$cZioB2Bx6sBnoSmtwCyVc.fjwKLMPbgFf/8mK4i3nzCSgBLTyFMyK', 'admin_perusahaan', 6, '2026-06-20 07:31:43', '2026-06-20 07:31:58');

--
-- Indexes for dumped tables
--

--
-- Indeks untuk tabel `lowongan`
--
ALTER TABLE `lowongan`
  ADD PRIMARY KEY (`id`),
  ADD KEY `perusahaan_id` (`perusahaan_id`),
  ADD KEY `created_by` (`created_by`);
ALTER TABLE `lowongan` ADD FULLTEXT KEY `ft_search` (`judul`,`lokasi`);

--
-- Indeks untuk tabel `perusahaan`
--
ALTER TABLE `perusahaan`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `nama` (`nama`);

--
-- Indeks untuk tabel `seleksi`
--
ALTER TABLE `seleksi`
  ADD PRIMARY KEY (`id`),
  ADD KEY `lowongan_id` (`lowongan_id`),
  ADD KEY `processed_by` (`processed_by`);

--
-- Indeks untuk tabel `user`
--
ALTER TABLE `user`
  ADD PRIMARY KEY (`id`),
  ADD UNIQUE KEY `email` (`email`),
  ADD KEY `perusahaan_id` (`perusahaan_id`);

--
-- AUTO_INCREMENT untuk tabel yang dibuang
--

--
-- AUTO_INCREMENT untuk tabel `lowongan`
--
ALTER TABLE `lowongan`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT untuk tabel `perusahaan`
--
ALTER TABLE `perusahaan`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

--
-- AUTO_INCREMENT untuk tabel `seleksi`
--
ALTER TABLE `seleksi`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=34;

--
-- AUTO_INCREMENT untuk tabel `user`
--
ALTER TABLE `user`
  MODIFY `id` int UNSIGNED NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;

--
-- Ketidakleluasaan untuk tabel pelimpahan (Dumped Tables)
--

--
-- Ketidakleluasaan untuk tabel `lowongan`
--
ALTER TABLE `lowongan`
  ADD CONSTRAINT `lowongan_ibfk_1` FOREIGN KEY (`perusahaan_id`) REFERENCES `perusahaan` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `lowongan_ibfk_2` FOREIGN KEY (`created_by`) REFERENCES `user` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `seleksi`
--
ALTER TABLE `seleksi`
  ADD CONSTRAINT `seleksi_ibfk_1` FOREIGN KEY (`lowongan_id`) REFERENCES `lowongan` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  ADD CONSTRAINT `seleksi_ibfk_2` FOREIGN KEY (`processed_by`) REFERENCES `user` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;

--
-- Ketidakleluasaan untuk tabel `user`
--
ALTER TABLE `user`
  ADD CONSTRAINT `user_ibfk_1` FOREIGN KEY (`perusahaan_id`) REFERENCES `perusahaan` (`id`) ON DELETE SET NULL ON UPDATE CASCADE;
COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
