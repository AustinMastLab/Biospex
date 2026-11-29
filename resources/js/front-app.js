/*
 * Copyright (C) 2014 - 2025, Biospex
 * biospex@gmail.com
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program.  If not, see <https://www.gnu.org/licenses/>.
 */

// Public pages. Imports run in the order written: the modal and the confetti global first, then the page scripts.
// No jQuery or Bootstrap JavaScript: interactions are Alpine (with Livewire) or plain JavaScript; Bootstrap is CSS only.
import "./modal.js";
import "./front-globals.js";
import "./common.js";
import "./tooltips.js";
import "./alpine-components.js";
