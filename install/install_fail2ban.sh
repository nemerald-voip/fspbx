#!/bin/bash

# Function to print success messages
print_success() {
    echo -e "\e[32m$1 \e[0m"
}

# Function to print error messages
print_error() {
    echo -e "\e[31m$1 \e[0m"
    exit 1
}

print_success "Installing Fail2Ban and Rsyslog for Nginx security..."

# ------------------------------
# 📌 Install Rsyslog & Enable It
# ------------------------------
if ! command -v rsyslogd &> /dev/null; then
    apt-get update && apt-get install -y rsyslog || print_error "Failed to install Rsyslog."
    systemctl enable rsyslog
    systemctl restart rsyslog
    print_success "Rsyslog installed and running."
else
    print_success "Rsyslog is already installed."
fi

# ------------------------------
# 📌 Install Fail2Ban
# ------------------------------
if ! command -v fail2ban-client &> /dev/null; then
    apt-get install -y fail2ban || print_error "Failed to install Fail2Ban."
    # Fresh Debian installs may have only journal-backed SSH logs.
    if [ ! -e /etc/fail2ban/jail.d/00-fspbx-sshd.conf ]; then
        printf '[sshd]\nbackend = systemd\n' > /etc/fail2ban/jail.d/00-fspbx-sshd.conf || exit 1
    fi
    print_success "Fail2Ban installed successfully."
else
    print_success "Fail2Ban is already installed."
fi

# ------------------------------
# 📌 Ensure Logging Works for Fail2Ban
# ------------------------------
print_success "Configuring Rsyslog to log Fail2Ban messages..."

cat > /etc/rsyslog.d/10-fail2ban.conf <<EOL
if \$programname == 'fail2ban' then /var/log/fail2ban.log
& stop
EOL

# Restart Rsyslog to apply changes
systemctl restart rsyslog
print_success "Rsyslog configured for Fail2Ban."

python3 "$(dirname "$0")/fail2ban/configure.py" --install || print_error "Could not configure the FS PBX web jail."
