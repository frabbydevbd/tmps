#!/bin/bash
# Deployment script for Creative LMS Website
# This script runs as the cit_tech user and handles Node.js environment setup
set -e  # Exit on any error
echo "=========================================="
echo "Starting deployment process..."
echo "=========================================="
# Define project directory
PROJECT_DIR="/home/cit_tech/projects/tech-diversity-account-admin-panel"
LOG_FILE="$HOME/logs/tech-diversity-account-admin-panel.log"

# Create log directory if it doesn't exist
mkdir -p "$(dirname "$LOG_FILE")" 2>/dev/null || true

# Function to log messages
log_message() {
    echo "[$(date '+%Y-%m-%d %H:%M:%S')] $1" | tee -a "$LOG_FILE" 2>/dev/null || echo "[$(date '+%Y-%m-%d %H:%M:%S')] $1"
}
# Function to handle errors
handle_error() {
    log_message "ERROR: Deployment failed at step: $1"
    exit 1
}
log_message "Deployment started by user: $(whoami)"
# Step 1: Navigate to project directory
log_message "Navigating to project directory: $PROJECT_DIR"
cd "$PROJECT_DIR" || handle_error "Failed to navigate to project directory"
# Step 2: Check if git repository exists
if [ ! -d ".git" ]; then
    handle_error "Git repository not found in $PROJECT_DIR"
fi
# Step 3: Stash any local changes
log_message "Stashing any local changes..."
git stash push -u -m "Auto-stash before deployment" || handle_error "Failed to stash local changes"

# Step 4: Pull latest code from develop branch
log_message "Pulling latest code from develop branch..."
git pull origin develop || handle_error "Failed to pull from develop branch"
git reset --hard origin/develop || handle_error "Failed to reset to origin/develop"
# Step 5: Install/Update dependencies
log_message "Installing/Updating dependencies..."

# Check if Node.js and npm are available
if ! command -v node >/dev/null 2>&1; then
    log_message "Node.js not found in PATH, trying to source Node.js environment..."
    # Try common Node.js installation paths
    if [ -f "$HOME/.nvm/nvm.sh" ]; then
        log_message "Loading NVM..."
        source "$HOME/.nvm/nvm.sh"
        nvm use node || log_message "WARNING: Failed to load Node.js via NVM"
    elif [ -f "/usr/local/bin/node" ]; then
        export PATH="/usr/local/bin:$PATH"
    elif [ -f "/opt/nodejs/bin/node" ]; then
        export PATH="/opt/nodejs/bin:$PATH"
    elif [ -d "$HOME/.local/share/nvm" ]; then
        export NVM_DIR="$HOME/.local/share/nvm"
        [ -s "$NVM_DIR/nvm.sh" ] && source "$NVM_DIR/nvm.sh"
    fi
fi

# Verify Node.js and npm are now available
if ! command -v node >/dev/null 2>&1; then
    handle_error "Node.js is not installed or not found in PATH"
fi

if ! command -v npm >/dev/null 2>&1; then
    handle_error "npm is not installed or not found in PATH"
fi

log_message "Node.js version: $(node --version)"
log_message "npm version: $(npm --version)"

# Install dependencies
if [ -f "package-lock.json" ]; then
    npm ci || handle_error "Failed to install dependencies with npm ci"
else
    npm install || handle_error "Failed to install dependencies with npm install"
fi

# Step 6: Build the project
log_message "Building the project..."
# Ensure npm is still available for build
if ! command -v npm >/dev/null 2>&1; then
    handle_error "npm not available for build step"
fi
npm run build || handle_error "Failed to build the project"

# Step 7: Set proper file permissions
log_message "Setting proper file permissions..."
# Only try to change ownership if running as root
if [ "$EUID" -eq 0 ]; then
    chown -R cit_tech:cit_tech "$PROJECT_DIR" || log_message "WARNING: Failed to set file ownership"
else
    log_message "Not running as root, skipping ownership changes..."
fi
find "$PROJECT_DIR" -type f -exec chmod 644 {} \; || log_message "WARNING: Failed to set file permissions"
find "$PROJECT_DIR" -type d -exec chmod 755 {} \; || log_message "WARNING: Failed to set directory permissions"
# Step 8: Restart PM2 processes
log_message "Restarting PM2 processes..."
if command -v pm2 >/dev/null 2>&1; then
    # Always run PM2 commands as the current user
    log_message "Current user: $(whoami)"
    pm2 restart all || log_message "WARNING: Failed to restart PM2 process"
    pm2 save || log_message "WARNING: Failed to save PM2 configuration"
else
    log_message "WARNING: PM2 not found, skipping PM2 restart"
fi
# Step 9: Clean up old backups (keep last 5)
log_message "Cleaning up old backups..."
BACKUP_BASE_DIR="/home/cit_tech/backups"
if [ -d "$BACKUP_BASE_DIR" ] && [ -w "$BACKUP_BASE_DIR" ]; then
    cd "$BACKUP_BASE_DIR"
    ls -t | grep "creative-lms-" | tail -n +6 | xargs -r rm -rf
    log_message "Old backups cleaned up"
    cd "$PROJECT_DIR"
else
    log_message "WARNING: Backup directory not writable or doesn't exist, skipping cleanup..."
fi
# Step 10: Verify deployment
log_message "Verifying deployment..."
if [ -f "$PROJECT_DIR/package.json" ] && [ -d "$PROJECT_DIR/dist" ]; then
    log_message "Deployment verification successful"
else
    log_message "WARNING: Build output directory 'dist' not found, but continuing..."
fi
log_message "=========================================="
log_message "Deployment completed successfully!"
log_message "=========================================="
