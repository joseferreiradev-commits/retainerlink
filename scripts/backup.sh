#!/bin/bash
# Automated daily backup script for RetainerLink

BACKUP_DIR="/backups/retainerlink"
DB_NAME="retainerlink"
DB_USER="retainerlink_user"
DB_PASS="your_password_here"
DATE=$(date +%Y%m%d_%H%M%S)
WEB_ROOT="/var/www/retainerlink"

# Create backup directory if it doesn't exist
mkdir -p $BACKUP_DIR

# Backup database
echo "Backing up database..."
mysqldump -u $DB_USER -p$DB_PASS $DB_NAME > $BACKUP_DIR/db_$DATE.sql

# Backup application files
echo "Backing up application files..."
tar -czf $BACKUP_DIR/files_$DATE.tar.gz $WEB_ROOT/public_html

# Backup storage files
echo "Backing up storage files..."
tar -czf $BACKUP_DIR/storage_$DATE.tar.gz $WEB_ROOT/public_html/storage

# Keep only last 30 days of backups
echo "Cleaning old backups..."
find $BACKUP_DIR -mtime +30 -delete

echo "Backup complete at $DATE"
