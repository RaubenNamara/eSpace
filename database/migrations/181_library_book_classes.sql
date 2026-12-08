-- eLibrary: the streams a teacher ticked as able to see a book. A book with no rows here is seen
-- by its whole department (as every book was before). Also created on first use
-- (App\Utils\LibraryAudience::ensureSchema), so running this by hand is optional.
CREATE TABLE IF NOT EXISTS library_book_classes (
    book_id INT NOT NULL,
    class_id INT NOT NULL,
    PRIMARY KEY (book_id, class_id),
    KEY idx_lbc_class (class_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
