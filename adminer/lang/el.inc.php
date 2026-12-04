<?php
namespace Adminer;

Lang::$translations = array(
	'System' => 'Σύστημα', // label for database system selection (MySQL, SQLite, ...)
	'Server' => 'Διακομιστής',
	'Username' => 'Όνομα Χρήστη',
	'Password' => 'Κωδικός',
	'Permanent login' => 'Μόνιμη Σύνδεση',
	'Login' => 'Σύνδεση',
	'Logout' => 'Αποσύνδεση',
	'Logged in as: %s' => 'Συνδεθήκατε ως %s',
	'Logout successful.' => 'Αποσυνδεθήκατε με επιτυχία.',
	'Invalid credentials.' => 'Εσφαλμένα Διαπιστευτήρια.',
	'Too many unsuccessful logins, try again in %d minute(s).' => array('Επανειλημμένες ανεπιτυχείς προσπάθειες σύνδεσης, δοκιμάστε ξανά σε %d λεπτό.', 'Επανειλημμένες ανεπιτυχείς προσπάθειες σύνδεσης, δοκιμάστε ξανά σε %d λεπτά.'),
	'Use the %s <a%s>plugin</a> if Adminer runs behind a reverse proxy.' => 'Χρησιμοποιήστε το <a%2$s>πρόσθετο</a> %1$s αν το Adminer εκτελείται πίσω από αντίστροφο διακομιστή μεσολάβησης.', // Claude Opus 5
	'Master password expired. <a href="https://www.adminer.org/en/extension/"%s>Implement</a> the %s method to make it permanent.' => 'Έληξε ο Κύριος Κωδικός. <a href="https://www.adminer.org/en/extension/"%s>Ενεργοποιήστε</a> τη μέθοδο %s για να τον κάνετε μόνιμο.',
	'Language' => 'Γλώσσα',
	'Invalid CSRF token. Submit the form again.' => 'Άκυρο κουπόνι CSRF. Στείλτε τη φόρμα ξανά.',
	'If you did not send this request from Adminer, close this page.' => 'Αν δε στείλατε αυτό το αίτημα από το Adminer, τότε κλείστε αυτή τη σελίδα.',
	'Not found.' => 'Δεν βρέθηκε.', // Claude Opus 5
	'No extension' => 'Καμία Επέκταση',
	'None of the supported PHP extensions (%s) are available.' => 'Καμία από τις υποστηριζόμενες επεκτάσεις PHP (%s) δεν είναι διαθέσιμη.',
	'Session support must be enabled.' => 'Πρέπει να είναι ενεργοποιημένη η υποστήριξη συνεδριών.',
	'Session expired. Please log in again.' => 'Η συνεδρία έληξε, παρακαλώ συνδεθείτε ξανά.',
	'%s version: %s through PHP extension %s' => '%s έκδοση: %s μέσω επέκτασης PHP %s',
	'Refresh' => 'Ανανέωση',

	'ltr' => 'ltr', // text direction - 'ltr' or 'rtl'

	'Privileges' => 'Δικαιώματα',
	'Create user' => 'Δημιουργία Χρήστη',
	'User has been dropped.' => 'Ο Χρήστης διαγράφηκε.',
	'User has been altered.' => 'Ο Χρήστης τροποποιήθηκε.',
	'User has been created.' => 'Ο Χρήστης δημιουργήθηκε.',
	'Hashed' => 'Κωδικοποιήθηκε',
	'Column' => 'Στήλη',
	'Routine' => 'Ρουτίνα',
	'Grant' => 'Παραχώρηση',
	'Revoke' => 'Ανάκληση',

	'Process list' => 'Λίστα διεργασιών',
	'%d process(es) have been killed.' => array('Τερματίστηκε %d διεργασία.', 'Τερματίστηκαν %d διεργασίες.'),
	'Kill' => 'Τερματισμός',

	'Variables' => 'Μεταβλητές',
	'Status' => 'Κατάσταση',

	'SQL command' => 'Εντολή SQL',
	'%d query(ies) executed OK.' => array('Το ερώτημα %d εκτελέστηκε ΟΚ.', 'Τα ερώτηματα %d εκτελέστηκαν ΟΚ.'),
	'Query executed OK, %d row(s) affected.' => array('Το ερώτημα εκτελέστηκε ΟΚ, επηρεάστηκε %d σειρά.', 'Το ερώτημα εκτελέστηκε ΟΚ, επηρεάστηκαν %d σειρές.'),
	'No commands to execute.' => 'Δεν υπάρχουν εντολές να εκτελεστούν.',
	'Error in query' => 'Σφάλμα στο ερώτημα',
	'Execute' => 'Εκτέλεση',
	'Stop on error' => 'Διακοπή όταν υπάρχει σφάλμα',
	'Show only errors' => 'Να εμφανίζονται μόνο τα σφάλματα',
	'%.3f s' => '%.3f s', // sprintf() format for time of the command
	'History' => 'Ιστορικό',
	'Clear' => 'Καθαρισμός',
	'Edit all' => 'Επεξεργασία όλων',

	'File upload' => 'Μεταφόρτωση αρχείου',
	'From server' => 'Από διακομιστή',
	'Webserver file %s' => 'Αρχείο %s από διακομιστή web',
	'Run file' => 'Εκτέλεση αρχείου',
	'File does not exist.' => 'Το αρχείο δεν υπάρχει.',
	'File uploads are disabled.' => 'Έχει απενεργοποιηθεί η μεταφόρτωση αρχείων.',
	'Unable to upload a file.' => 'Αδυναμία μεταφόρτωσης αρχείου.',
	'Maximum allowed file size is %sB.' => 'Το μέγιστο επιτρεπόμενο μέγεθος αρχείου είναι %sB.',
	'The POST data is too large. Reduce the data or increase the %s configuration directive.' => 'Πολλά δεδομένα POST. Μείωστε τα περιεχόμενα ή αυξήστε την σχετική ρύθμιση %s.',
	'You can upload a large SQL file via FTP and import it from the server.' => 'Μπορείτε να μεταφορτώσετε ένα μεγάλο αρχείο SQL μέσω FTP και να το εισάγετε από το διακομιστή.',
	'You are offline.' => 'Βρίσκεστε εκτός σύνδεσης.',
	'Menu' => 'Μενού', // Claude Opus 5
	'Documentation' => 'Τεκμηρίωση', // Claude Opus 5
	'Database management in a single PHP file' => 'Διαχείριση βάσεων δεδομένων σε ένα μόνο αρχείο PHP', // Claude Opus 5

	'Export' => 'Εξαγωγή',
	'Output' => 'Αποτέλεσμα',
	'open' => 'άνοιγμα',
	'save' => 'αποθήκευση',
	'Saving…' => 'Γίνεται Αποθήκευση…',
	'Format' => 'Μορφή',
	'Data' => 'Δεδομένα',

	'Database' => 'Β. Δεδομένων',
	'Use' => 'χρήση',
	'Select database' => 'Επιλέξτε Β.Δ.',
	'Database has been dropped.' => 'Η Β.Δ. διαγράφηκε.',
	'Databases have been dropped.' => 'Οι Β.Δ. διαγράφηκαν.',
	'Database has been created.' => 'Η Β.Δ. δημιουργήθηκε.',
	'Database has been renamed.' => 'Η. Β.Δ. μετονομάστηκε.',
	'Database has been altered.' => 'Η Β.Δ. τροποποιήθηκε.',
	'Alter database' => 'Τροποποίηση Β.Δ.',
	'Create database' => 'Δημιουργία Β.Δ.',
	'Database schema' => 'Σχήμα Β.Δ.',

	'Permanent link' => 'Μόνιμος Σύνδεσμος', // link to current database schema layout

	'#,##0' => '#.##0',
	'0123456789' => '0123456789',
	'Engine' => 'Μηχανή',
	'Collation' => 'Collation',
	'Data Length' => 'Μήκος Δεδομένων',
	'Index Length' => 'Μήκος Δείκτη',
	'Data Free' => 'Δεδομένα Ελεύθερα',
	'Rows' => 'Σειρές',
	'%d in total' => '%d συνολικά',
	'Analyze' => 'Ανάλυση',
	'Optimize' => 'Βελτιστοποίηση',
	'Vacuum' => 'Καθαρισμός',
	'Check' => 'Έλεγχος',
	'Repair' => 'Επιδιόρθωση',
	'Truncate' => 'Περικοπή',
	'Tables have been truncated.' => 'Οι πίνακες περικόπηκαν.',
	'Move to another database' => 'Μεταφορά σε άλλη Β.Δ.',
	'Move' => 'Μεταφορά',
	'Tables have been moved.' => 'Οι πίνακες μεταφέρθηκαν.',
	'Copy' => 'Αντιγραφή',
	'Tables have been copied.' => 'Οι πίνακες αντιγράφηκαν.',

	'Routines' => 'Ρουτίνες',
	'Routine has been called, %d row(s) affected.' => array('Η ρουτίνα εκτελέστηκε, επηρεάστηκε %d σειρά.', 'Η ρουτίνα εκτελέστηκε, επηρεάστηκαν %d σειρές.'),
	'Call' => 'Εκτέλεση',
	'Parameter name' => 'Όνομα παραμέτρου',
	'Create procedure' => 'Δημιουργία διαδικασίας',
	'Create function' => 'Δημιουργία Συνάρτησης',
	'Routine has been dropped.' => 'Η ρουτίνα διαγράφηκε.',
	'Routine has been altered.' => 'Η ρουτίνα τροποποιήθηκε.',
	'Routine has been created.' => 'Η ρουτίνα δημιουργήθηκε.',
	'Alter function' => 'Τροποποίηση λειτουργίας',
	'Alter procedure' => 'Τροποποίηση διαδικασίας',
	'Return type' => 'Επιστρεφόμενος τύπος',

	'Events' => 'Γεγονός',
	'Event has been dropped.' => 'Το γεγονός διαγράφηκε.',
	'Event has been altered.' => 'Το γεγονός τροποποιήθηκε.',
	'Event has been created.' => 'Το γεγονός δημιουργήθηκε.',
	'Alter event' => 'Τροποποίηση γεγονότος',
	'Create event' => 'Δημιουργία γεγονότος',
	'At given time' => 'Σε προκαθορισμένο χρόνο',
	'Every' => 'Κάθε',
	'Schedule' => 'Προγραμματισμός',
	'Start' => 'Έναρξη',
	'End' => 'Λήξη',
	'On completion preserve' => 'Κατά την ολοκλήρωση διατήρησε',

	'Tables' => 'Πίνακες',
	'Tables and views' => 'Πίνακες και Προβολές',
	'All' => 'Όλα', // Claude Opus 5
	'Table' => 'Πίνακας',
	'No tables.' => 'Χωρίς πίνακες.',
	'Alter table' => 'Τροποποίηση πίνακα',
	'Create table' => 'Δημιουργία πίνακα',
	'Table has been dropped.' => 'Ο πίνακας διαγράφηκε.',
	'Tables have been dropped.' => 'Οι πίνακες διαγράφηκαν.',
	'Tables have been optimized.' => 'Οι πίνακες βελτιστοποιήθηκαν.',
	'Table has been altered.' => 'Ο πίνακας τροποποιήθηκε.',
	'Table has been created.' => 'Ο πίνακας δημιουργήθηκε.',
	'Table name' => 'Όνομα πίνακα',
	'Show structure' => 'Προβολή δομής',
	'engine' => 'μηχανή',
	'collation' => 'collation',
	'Column name' => 'Όνομα στήλης',
	'Type' => 'Τύπος',
	'Length' => 'Μήκος',
	'Auto Increment' => 'Αυτόματη αρίθμηση',
	'Options' => 'Επιλογές',
	'Comment' => 'Σχόλιο',
	'Default value' => 'Προεπιλεγμένη τιμή',
	'Default values' => 'Προεπιλεγμένες τιμές',
	'Drop' => 'Διαγραφή',
	'Are you sure?' => 'Είστε σίγουρος;',
	'Size' => 'Μέγεθος',
	'Compute' => 'Υπολογισμός',
	'Remove' => 'Αφαίρεση',
	'Maximum number of allowed fields exceeded. Please increase %s.' => 'Υπέρβαση μέγιστου επιτρεπόμενου αριθμού πεδίων. Παρακαλώ αυξήστε %s.',

	'Partition by' => 'Τμηματοποίηση ανά',
	'Partitions' => 'Τμήματα',
	'Partition name' => 'Όνομα Τμήματος',
	'Values' => 'Τιμές',

	'View' => 'Προβολή',
	'Materialized view' => 'Υλοποιημένη προβολή',
	'View has been dropped.' => 'Η προβολή διαγράφηκε.',
	'View has been altered.' => 'Η προβολή τροποποιήθηκε.',
	'View has been created.' => 'Η προβολή δημιουργήθηκε.',
	'Alter view' => 'Τροποποίηση προβολής',
	'Create view' => 'Δημιουργία προβολής',

	'Indexes' => 'Δείκτες',
	'Indexes have been altered.' => 'Οι δείκτες τροποποιήθηκαν.',
	'Alter indexes' => 'Τροποποίηση δεικτών',
	'Add next' => 'Προσθήκη επόμενου',
	'Index Type' => 'Τύπος δείκτη',
	'length' => 'μήκος',
	'operator class' => 'κλάση τελεστών', // Claude Fable 5

	'Foreign keys' => 'Εξαρτημένα κλειδιά',
	'Foreign key has been dropped.' => 'Το εξαρτημένο κλειδί διαγράφηκε.',
	'Foreign key has been altered.' => 'Το εξαρτημένο κλειδί τροποποιήθηκε.',
	'Foreign key has been created.' => 'Το εξαρτημένο κλειδί δημιουργήθηκε.',
	'Target table' => 'Πίνακας Στόχος',
	'Change' => 'Αλλαγή',
	'Source' => 'Πηγή',
	'Target' => 'Στόχος',
	'Add column' => 'Προσθήκη στήλης',
	'Alter' => 'Τροποποίηση',
	'Alter foreign key' => 'Τροποποίηση εξαρτημένου κλειδιού', // Claude Opus 5
	'Create foreign key' => 'Δημιουργία εξαρτημένου κλειδιού', // Claude Opus 5
	'ON DELETE' => 'ΚΑΤΑ ΤΗ ΔΙΑΓΡΑΦΗ',
	'ON UPDATE' => 'ΚΑΤΑ ΤΗΝ ΑΛΛΑΓΗ',
	'Source and target columns must have the same data type, there must be an index on the target columns and the referenced data must exist.' => 'Οι στήλες στην πηγή και το στόχο πρέπει να έχουν τον ίδιο τύπο, πρέπει να υπάρχει δείκτης στη στήλη στόχο και να υπάρχουν εξαρτημένα δεδομένα.',

	'Triggers' => 'Εναύσματα',
	'Trigger has been dropped.' => 'Το έναυσμα διαγράφηκε.',
	'Trigger has been altered.' => 'Το έναυσμα τροποποιήθηκε.',
	'Trigger has been created.' => 'Το έναυσμα δημιουργήθηκε.',
	'Alter trigger' => 'Τροποποίηση εναύσματος',
	'Create trigger' => 'Δημιουργία εναύσματος',
	'Time' => 'Ώρα',
	'Event' => 'Γεγονός',
	'Name' => 'Όνομα',

	'select' => 'επιλογή',
	'Select' => 'Επιλογή',
	'Select data' => 'Επιλέξτε δεδομένα',
	'Functions' => 'Λειτουργίες',
	'Aggregation' => 'Άθροισμα',
	'Search' => 'Αναζήτηση',
	'anywhere' => 'παντού',
	'Search data in tables' => 'Αναζήτηση δεδομένων στους πίνακες',
	'Sort' => 'Ταξινόμηση',
	'descending' => 'Φθίνουσα',
	'Limit' => 'Όριο',
	'Limit rows' => 'Περιορισμός σειρών',
	'Text length' => 'Μήκος κειμένου',
	'Action' => 'Ενέργεια',
	'Full table scan' => 'Πλήρης σάρωση πινάκων',
	'Unable to select the table.' => 'Δεν είναι δυνατή η επιλογή πίνακα.',
	'No rows.' => 'Χωρίς σειρές.',
	'%d / ' => '%d / ',
	'%d row(s)' => array('%d σειρά', '%d σειρές'),
	'Page' => 'Σελίδα',
	'last' => 'τελευταία',
	'Load more data' => 'Φόρτωση κι άλλων δεδομένων',
	'Loading…' => 'Φορτώνει…',
	'Whole result' => 'Όλο το αποτέλεσμα',
	'%d byte(s)' => array('%d byte', '%d bytes'),

	'Import' => 'Εισαγωγή',
	'%d row(s) have been imported.' => array('%d σειρά εισήχθη.', '%d σειρές εισήχθησαν.'),
	'File must be in UTF-8 encoding.' => 'Το αρχείο πρέπει να έχει κωδικοποίηση UTF-8.',

	'All rows on this page' => 'Όλες οι γραμμές αυτής της σελίδας', // Claude Opus 5
	'Modify' => 'Τροποποίηση', // in-place editing in select
	'Ctrl+click on a value to modify it.' => 'Πιέστε Ctrl+click σε μια τιμή για να την τροποποιήσετε.',
	'Use the edit link to modify this value.' => 'Χρησιμοποιήστε το σύνδεσμο επεξεργασία για να τροποποιήσετε την τιμή.',

	'Item%s has been inserted.' => 'Η εγγραφή%s εισήχθη.', // %s can contain auto-increment value
	'Item has been deleted.' => 'Η εγγραφή διαγράφηκε.',
	'Item has been updated.' => 'Η εγγραφή ενημερώθηκε.',
	'%d item(s) have been affected.' => array('Επηρεάστηκε %d εγγραφή.', 'Επηρεάστηκαν %d εγγραφές.'),
	'New item' => 'Νέα εγγραφή',
	'original' => 'πρωτότυπο',
	'empty' => 'κενό', // label for value '' in enum data type
	'edit' => 'επεξεργασία',
	'Edit' => 'Επεξεργασία',
	'Insert' => 'Εισαγωγή',
	'insert' => 'εισαγωγή',
	'Save' => 'Αποθήκευση',
	'Save and continue editing' => 'Αποθήκευση και συνέχεια επεξεργασίας',
	'Save and insert next' => 'Αποθήκευση και εισαγωγή επόμενου',
	'Selected' => 'Επιλεγμένα',
	'Clone' => 'Κλωνοποίηση',
	'Delete' => 'Διαγραφή',
	'You have no privileges to update this table.' => 'Δεν έχετε δικαίωμα να τροποποιήσετε αυτό τον πίνακα.',

	// data type descriptions
	'Numbers' => 'Αριθμοί',
	'Date and time' => 'Ημερομηνία και ώρα',
	'Strings' => 'Κείμενο',
	'Binary' => 'Δυαδικό',
	'Lists' => 'Λίστες',
	'Network' => 'Δίκτυο',
	'Geometry' => 'Γεωμετρία',
	'Ranges' => 'Εύρη', // Claude Opus 5
	'Relations' => 'Συσχετήσεις',

	'Editor' => 'Επεξεργαστής',
	'Data editing in a single PHP file' => 'Επεξεργασία δεδομένων σε ένα μόνο αρχείο PHP', // Claude Opus 5
	'$1-$3-$5' => '$5/$3/$1', // date format in Editor: $1 yyyy, $2 yy, $3 mm, $4 m, $5 dd, $6 d
	'[yyyy]-mm-dd' => 'ηη/μμ/[εεεε]', // hint for date format - use language equivalents for day, month and year shortcuts
	'HH:MM:SS' => 'ΩΩ:ΛΛ:ΔΔ', // hint for time format - use language equivalents for hour, minute and second shortcuts
	'now' => 'τώρα',
	'yes' => 'ναι',
	'no' => 'όχι',

	'File exists.' => 'Το αρχείο υπάρχει.', // general SQLite error in create, drop or rename database
	'Please use one of these file extensions: %s.' => 'Παρακαλώ χρησιμοποιείστε μια από τις επεκτάσεις %s.',

	// PostgreSQL and MS SQL schema support
	'Alter schema' => 'Τροποποίηση σχήματος',
	'Create schema' => 'Δημιουργία σχήματος',
	'Schema has been dropped.' => 'Το σχήμα διαγράφηκε.',
	'Schema has been created.' => 'Το σχήμα δημιουργήθηκε.',
	'Schema has been altered.' => 'Το σχήμα τροποποιήθηκε.',
	'Schema' => 'Σχήμα',

	// PostgreSQL sequences support
	'Sequences' => 'Αλληλουχία',
	'Create sequence' => 'Δημιουργία αλληλουχίας',
	'Sequence has been dropped.' => 'Η αλληλουχία διαγράφηκε.',
	'Sequence has been created.' => 'Η αλληλουχία δημιουργήθηκε.',
	'Sequence has been altered.' => 'Η αλληλουχία τροποποιήθηκε.',
	'Alter sequence' => 'Τροποποίηση αλληλουχίας',

	// PostgreSQL user-defined types support
	'User types' => 'Τύποι χρήστη',
	'Create type' => 'Δημιουργία τύπου',
	'Type has been dropped.' => 'Ο τύπος διαγράφηκε.',
	'Type has been created.' => 'Ο τύπος δημιουργήθηκε.',
	'Type has been altered.' => 'Ο τύπος τροποποιήθηκε.', // Claude Opus 5
	'Alter type' => 'Τροποποίηση τύπου',
	'Extensions' => 'Επεκτάσεις', // Claude Opus 5
	'Version' => 'Έκδοση', // Claude Opus 5
	'Check has been dropped.' => 'Ο έλεγχος διαγράφηκε.', // Claude Fable 5
	'Check has been altered.' => 'Ο έλεγχος τροποποιήθηκε.', // Claude Fable 5
	'Check has been created.' => 'Ο έλεγχος δημιουργήθηκε.', // Claude Fable 5
	'Alter check' => 'Τροποποίηση ελέγχου', // Claude Fable 5
	'Create check' => 'Δημιουργία ελέγχου', // Claude Fable 5
	'Drop %s?' => 'Διαγραφή %s;', // Claude Fable 5
	'overwrite' => 'αντικατάσταση', // Claude Fable 5
	'DB' => 'ΒΔ', // Claude Fable 5
	'System%s' => 'Σύστημα%s', // Claude Opus 5
	'Algorithm' => 'Αλγόριθμος', // Claude Fable 5
	'Columns' => 'Στήλες', // Claude Fable 5
	'Condition' => 'Συνθήκη', // Claude Fable 5
	'%s queries are not supported.' => 'Τα ερωτήματα %s δεν υποστηρίζονται.', // Claude Fable 5
	'Warnings' => 'Προειδοποιήσεις', // Claude Fable 5
	'Inherits from' => 'Κληρονομεί από', // Claude Fable 5
	'Checks' => 'Έλεγχοι', // Claude Fable 5
	'Inherited by' => 'Κληρονομείται από', // Claude Fable 5
	'Shadow tables' => 'Σκιώδεις πίνακες', // Claude Opus 5
	'hostname[:port] or :socket' => 'hostname[:port] ή :socket', // Claude Fable 5
	'Adminer does not support accessing a database without a password.' => 'Το Adminer δεν υποστηρίζει πρόσβαση σε βάση δεδομένων χωρίς κωδικό.', // Claude Fable 5
	'Thanks for using Adminer. Consider <a%s>donating</a>.' => 'Ευχαριστούμε που χρησιμοποιείτε το Adminer, σκεφτείτε να κάνετε μια <a%s>δωρεά</a>.', // Claude Fable 5
	'Donate' => 'Δωρεά', // Claude Opus 5.5
	'The action will be performed after successful login with the same credentials.' => 'Η ενέργεια θα εκτελεστεί μετά από επιτυχή σύνδεση με τα ίδια διαπιστευτήρια.', // Claude Fable 5
	'Invalid server.' => 'Μη έγκυρος διακομιστής.', // Claude Fable 5
	'Connecting to privileged ports is not allowed.' => 'Η σύνδεση σε προνομιούχες θύρες δεν επιτρέπεται.', // Claude Fable 5
	'There is a space in the entered password, which might be the cause.' => 'Υπάρχει ένα κενό στον κωδικό που εισαγάγατε, το οποίο μπορεί να είναι η αιτία.', // Claude Fable 5
	'Loaded plugins' => 'Φορτωμένα πρόσθετα', // Claude Fable 5
	'screenshot' => 'στιγμιότυπο οθόνης', // Claude Fable 5
	'Increase %s.' => 'Αυξήστε το %s.', // Claude Fable 5
	'Unknown error.' => 'Άγνωστο σφάλμα.', // Claude Fable 5
	'%s must <a%s>return an array</a>.' => 'Το %s πρέπει να <a%s>επιστρέφει έναν πίνακα</a>.', // Claude Fable 5
	'<a%s>Configure</a> %s in %s.' => '<a%s>Ρυθμίστε</a> το %s στο %s.', // Claude Fable 5
	'Every plugin must <a%s>be an object</a>.' => 'Κάθε πρόσθετο πρέπει να <a%s>είναι αντικείμενο</a>.', // Claude Opus 5
	'Disable %s or enable the %s or %s extension.' => 'Απενεργοποιήστε τη ρύθμιση %s ή ενεργοποιήστε τις επεκτάσεις %s ή %s.', // Claude Opus 5
	'The database does not support passwords.' => 'Η βάση δεδομένων δεν υποστηρίζει κωδικό.', // Claude Fable 5
	'The server accepts any password, so filling it in protects nothing.' => 'Ο διακομιστής δέχεται οποιονδήποτε κωδικό, οπότε η συμπλήρωσή του δεν προστατεύει τίποτα.', // Claude Opus 5
	'Require a password.' => 'Απαίτηση κωδικού.', // Claude Opus 5
	'Save %s next to Adminer to require the entered password:' => 'Αποθηκεύστε το %s δίπλα στο Adminer για να απαιτείται ο κωδικός που εισαγάγατε:', // Claude Opus 5
	'Save %s next to Adminer to require the password %s:' => 'Αποθηκεύστε το %s δίπλα στο Adminer για να απαιτείται ο κωδικός %s:', // Claude Opus 5
	'Add this line to %s to require the entered password:' => 'Προσθέστε αυτή τη γραμμή στο %s για να απαιτείται ο κωδικός που εισαγάγατε:', // Claude Opus 5
	'Add this line to %s to require the password %s:' => 'Προσθέστε αυτή τη γραμμή στο %s για να απαιτείται ο κωδικός %s:', // Claude Opus 5
	'More options' => 'Περισσότερες επιλογές', // Claude Opus 5
	'Require a password verified by Adminer' => 'Απαιτεί κωδικό που ελέγχεται από το Adminer', // Claude Opus 5
	'Operator' => 'Τελεστής', // Claude Opus 5.5
	'Value' => 'Τιμή', // Claude Opus 5.5
	'Definition' => 'Ορισμός', // Claude Opus 5.5
	'(opens in a new window)' => '(ανοίγει σε νέο παράθυρο)', // Claude Opus 5.5
	'None' => 'Κανένα', // Claude Opus 5.5
	'Breadcrumb' => 'Διαδρομή πλοήγησης', // Claude Opus 5.5
	'unknown' => 'άγνωστο', // Claude Opus 5.5
	'approximately' => 'περίπου', // Claude Opus 5.5
);

// run `php ../../lang.php el` to update this file
