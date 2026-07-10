#!/usr/bin/env python3
import os

file_path = 'Homeddd.php'

with open(file_path, 'r', encoding='utf-8') as f:
    content = f.read()

# Replace body style without padding with body style with padding
content = content.replace(
    'body style="background: var(--bs-gray-400);text-align: center;"',
    'body style="background: var(--bs-gray-400);text-align: center;padding-top: 80px;"'
)

with open(file_path, 'w', encoding='utf-8') as f:
    f.write(content)

print("Updated Homeddd.php successfully")
